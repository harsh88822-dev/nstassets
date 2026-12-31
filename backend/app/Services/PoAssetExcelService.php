<?php

namespace App\Services;

use App\Models\CustomerPo;
use App\Models\User;
use App\Support\XlsxWorkbook;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PoAssetExcelService
{
    public function __construct(private readonly PoAssetEntryService $entries) {}

    /**
     * @return list<string>
     */
    public function columns(): array
    {
        return [
            'Unit',
            'Category',
            'Sub category',
            'Product',
            'Serial number',
            'MAC address',
            'Warranty start',
            'Warranty end',
            'Saved',
        ];
    }

    public function download(User $user, CustomerPo $po): StreamedResponse
    {
        $sheet = $this->entries->sheet($user, $po);
        $rows = [$this->columns()];
        foreach ($sheet['rows'] as $row) {
            if (! empty($row['bound_spare'])) {
                continue;
            }
            $rows[] = [
                $row['unit_index'],
                $row['category'] ?? '',
                $row['subcategory'] ?? '',
                $row['product'],
                $row['serial_number'] ?? '',
                $row['mac_address'] ?? '',
                $this->displayDate($row['warranty_start'] ?? null),
                $this->displayDate($row['warranty_end'] ?? null),
                $row['saved'] ? 'Yes' : 'No',
            ];
        }

        $path = tempnam(sys_get_temp_dir(), 'poa');
        if ($path === false) {
            throw ValidationException::withMessages([
                'file' => 'The Excel sheet could not be created.',
            ]);
        }

        $xlsx = $path.'.xlsx';
        @unlink($path);

        $poLabel = $po->purchase_order_number ?: $po->po_number;
        XlsxWorkbook::write($xlsx, [
            [
                'name' => 'Incoming Assets',
                'rows' => $rows,
            ],
            [
                'name' => 'Instructions',
                'rows' => [
                    ['How to fill this sheet'],
                    ['This sheet is for PO '.$poLabel.'. Upload it back on the same PO.'],
                    ['Each row is one unit for data entry. After a received quantity is recorded, the sheet lists only the received units.'],
                    ['Do not change Unit, Category, Sub category, or Product. Do not add or remove rows.'],
                    ['Fill Serial number. MAC address, Warranty start, and Warranty end are optional.'],
                    ['Enter warranty dates as dd/mm/yyyy.'],
                    ['Active units need a serial number before the assets are saved.'],
                    ['Passive units can leave serial, MAC, and warranty fields blank.'],
                    ['Rows marked Saved are already assets. Upload leaves those rows unchanged.'],
                    ['After upload, choose a location and save the assets.'],
                ],
            ],
        ]);

        $filename = 'incoming-assets-'.preg_replace('/[^A-Za-z0-9._-]+/', '-', $poLabel).'.xlsx';

        return response()->streamDownload(function () use ($xlsx): void {
            readfile($xlsx);
            @unlink($xlsx);
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    /**
     * @return array{filled: int, skipped_saved: int, errors: list<array{row: int, message: string}>, sheet: array<string, mixed>}
     */
    public function upload(User $user, CustomerPo $po, UploadedFile $file): array
    {
        $parsed = $this->readRows($file);
        $sheet = $this->entries->sheet($user, $po);
        $units = [];
        $draft = [];
        $queues = [];
        foreach ($sheet['rows'] as $row) {
            if (! empty($row['bound_spare'])) {
                continue;
            }
            $key = (string) ($row['row_key'] ?? ($row['customer_po_item_id'].':'.$row['unit_index']));
            $units[$key] = $row;
            $queues[$this->matchKey($row['category'] ?? '', $row['subcategory'] ?? '', $row['product'], (string) $row['unit_index'])][] = $key;
            if (! $row['saved']) {
                $draft[$key] = [
                    'customer_po_item_id' => $row['customer_po_item_id'],
                    'product_type_id' => $row['product_type_id'] ?? null,
                    'unit_index' => $row['unit_index'],
                    'active_passive' => $row['active_passive'],
                    'location_id' => $row['location_id'],
                    'serial_number' => $row['serial_number'],
                    'mac_address' => $row['mac_address'],
                    'warranty_start' => $row['warranty_start'],
                    'warranty_end' => $row['warranty_end'],
                ];
            }
        }

        $seen = [];
        $filled = 0;
        $skipped = 0;
        $errors = [];

        foreach ($parsed as $row) {
            $key = $this->matchUnit($row['values'], $units, $queues, $seen);
            if ($key === null) {
                $errors[] = ['row' => $row['number'], 'message' => 'This row does not match a unit on this PO. Download the sheet again and keep Unit, Category, Sub category, and Product unchanged.'];

                continue;
            }
            if (isset($seen[$key])) {
                $errors[] = ['row' => $row['number'], 'message' => 'This unit is repeated in the sheet.'];

                continue;
            }
            $seen[$key] = true;

            if ($units[$key]['saved']) {
                $skipped++;

                continue;
            }

            try {
                $serial = $this->blank($row['values']['serial_number']);
                $mac = $this->blank($row['values']['mac_address']);
                $start = $this->date($row['values']['warranty_start'], 'Warranty start');
                $end = $this->date($row['values']['warranty_end'], 'Warranty end');
                if ($mac !== null && ! preg_match('/^([0-9A-Fa-f]{2}[:-]){5}[0-9A-Fa-f]{2}$|^([0-9A-Fa-f]{4}\.){2}[0-9A-Fa-f]{4}$|^[0-9A-Fa-f]{12}$/', $mac)) {
                    throw ValidationException::withMessages([
                        'mac_address' => 'Enter a MAC address like AA:BB:CC:DD:EE:FF.',
                    ]);
                }
                if ($start && $end && $end < $start) {
                    throw ValidationException::withMessages([
                        'warranty_end' => 'Warranty end cannot be before the start date.',
                    ]);
                }
            } catch (ValidationException $exception) {
                $errors[] = ['row' => $row['number'], 'message' => collect($exception->errors())->flatten()->first() ?: 'This row could not be read.'];

                continue;
            }

            $draft[$key]['serial_number'] = $serial;
            $draft[$key]['mac_address'] = $mac;
            $draft[$key]['warranty_start'] = $start;
            $draft[$key]['warranty_end'] = $end;
            $filled++;
        }

        $this->entries->saveDraft($user, $po, array_values($draft));

        return [
            'filled' => $filled,
            'skipped_saved' => $skipped,
            'errors' => $errors,
            'sheet' => $this->entries->sheet($user, $po->fresh()),
        ];
    }

    /**
     * @return list<array{number: int, values: array<string, string>}>
     */
    private function readRows(UploadedFile $file): array
    {
        $path = $file->getRealPath() ?: $file->getPathname();
        try {
            $rows = XlsxWorkbook::read($path, 'Incoming Assets');
        } catch (ValidationException) {
            $rows = XlsxWorkbook::read($path, 'PO Assets');
        }
        if ($rows === []) {
            throw ValidationException::withMessages([
                'file' => 'The Excel sheet is empty.',
            ]);
        }

        $header = array_map(fn (string $value) => $this->headerKey($value), $rows[0]['values']);
        $required = ['unit', 'category', 'sub_category', 'product', 'serial_number', 'mac_address', 'warranty_start', 'warranty_end'];
        foreach ($required as $column) {
            if (! in_array($column, $header, true)) {
                throw ValidationException::withMessages([
                    'file' => 'The Excel header is missing required columns. Download the sheet for this PO and keep the column names.',
                ]);
            }
        }

        $parsed = [];
        foreach (array_slice($rows, 1) as $row) {
            $values = [];
            foreach ($header as $index => $key) {
                if ($key === '') {
                    continue;
                }
                $values[$key] = trim((string) ($row['values'][$index] ?? ''));
            }
            if ($this->rowBlank($values)) {
                continue;
            }
            $parsed[] = ['number' => $row['number'], 'values' => $values + [
                'line_id' => '',
                'unit' => '',
                'category' => '',
                'sub_category' => '',
                'product' => '',
                'serial_number' => '',
                'mac_address' => '',
                'warranty_start' => '',
                'warranty_end' => '',
            ]];
        }

        if ($parsed === []) {
            throw ValidationException::withMessages([
                'file' => 'The Excel sheet has a header but no unit rows.',
            ]);
        }

        return $parsed;
    }

    /**
     * @param  array<string, string>  $values
     */
    private function rowBlank(array $values): bool
    {
        foreach (['unit', 'category', 'sub_category', 'product', 'serial_number', 'mac_address', 'warranty_start', 'warranty_end'] as $key) {
            if (($values[$key] ?? '') !== '') {
                return false;
            }
        }

        return true;
    }

    private function headerKey(string $value): string
    {
        $key = strtolower(trim($value));
        $key = str_replace(['/', '-'], ' ', $key);
        $key = preg_replace('/\s+/', '_', $key) ?? $key;

        return match ($key) {
            'line_id', 'lineid' => 'line_id',
            'unit', 'unit_index' => 'unit',
            'category' => 'category',
            'sub_category', 'subcategory' => 'sub_category',
            'product', 'product_name' => 'product',
            'serial_number', 'serial' => 'serial_number',
            'mac_address', 'mac' => 'mac_address',
            'warranty_start' => 'warranty_start',
            'warranty_end' => 'warranty_end',
            'saved' => 'saved',
            default => $key,
        };
    }

    /**
     * @param  array<string, string>  $values
     * @param  array<string, array<string, mixed>>  $units
     * @param  array<string, list<string>>  $queues
     * @param  array<string, true>  $seen
     */
    private function matchUnit(array $values, array $units, array $queues, array $seen): ?string
    {
        $unit = (int) ($values['unit'] ?? 0);
        $itemId = (int) ($values['line_id'] ?? 0);
        if ($itemId > 0 && $unit > 0) {
            $key = $itemId.'.'.$unit;
            if (isset($units[$key])) {
                return $key;
            }
            $legacy = $itemId.':'.$unit;
            if (isset($units[$legacy])) {
                return $legacy;
            }
        }

        $identity = $this->matchKey($values['category'] ?? '', $values['sub_category'] ?? '', $values['product'] ?? '', (string) $unit);
        $fallback = null;
        foreach ($queues[$identity] ?? [] as $key) {
            if (! isset($seen[$key])) {
                return $key;
            }
            $fallback ??= $key;
        }

        return $fallback;
    }

    private function matchKey(string $category, string $subcategory, string $product, string $unit): string
    {
        return mb_strtolower(trim($category)).'|'.mb_strtolower(trim($subcategory)).'|'.$this->productKey($product).'|'.(int) $unit;
    }

    private function productKey(string $product): string
    {
        $product = trim($product);
        $product = preg_replace('/\s*·\s*PRD-\d+\s*$/i', '', $product) ?? $product;

        return mb_strtolower($product);
    }

    private function blank(string $value): ?string
    {
        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }

    private function date(string $value, string $label): ?string
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }

        if (preg_match('/^(\d{1,2})\/(\d{1,2})\/(\d{4})$/', $value, $match) === 1) {
            $day = (int) $match[1];
            $month = (int) $match[2];
            $year = (int) $match[3];
            if (checkdate($month, $day, $year)) {
                return sprintf('%04d-%02d-%02d', $year, $month, $day);
            }
        }

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1) {
            [$year, $month, $day] = array_map('intval', explode('-', $value));
            if (checkdate($month, $day, $year)) {
                return $value;
            }
        }

        if (is_numeric($value) && (float) $value > 20000) {
            $timestamp = ((int) $value - 25569) * 86400;

            return gmdate('Y-m-d', $timestamp);
        }

        throw ValidationException::withMessages([
            'date' => 'Enter '.$label.' as dd/mm/yyyy.',
        ]);
    }

    private function displayDate(?string $value): string
    {
        if (! $value || ! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $match)) {
            return $value ?? '';
        }

        return $match[3].'/'.$match[2].'/'.$match[1];
    }
}
