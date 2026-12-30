<?php

namespace App\Services;

use App\Models\Asset;
use App\Models\AssetStatus;
use App\Models\Category;
use App\Models\EndCustomer;
use App\Models\ImportError;
use App\Models\ImportHistory;
use App\Models\Location;
use App\Models\Manufacturer;
use App\Models\ProductType;
use App\Models\Project;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AssetImportService
{
    public function __construct(private readonly AssetService $assets) {}

    /**
     * @return list<string>
     */
    public function requiredColumns(): array
    {
        return [
            'project_code',
            'category',
            'subcategory',
            'brand',
            'model',
            'location_name',
            'serial_number',
        ];
    }

    /**
     * @return list<string>
     */
    public function optionalColumns(): array
    {
        return [
            'product_name',
            'status',
            'customer_code',
            'contract_number',
            'assigned_email',
            'ip_address',
            'hostname',
            'mac_address',
            'warranty_start',
            'warranty_end',
            'purchase_date',
            'installation_date',
            'description',
            'remarks',
        ];
    }

    /**
     * @return list<string>
     */
    public function columns(): array
    {
        return array_merge($this->requiredColumns(), $this->optionalColumns());
    }

    public function template(): StreamedResponse
    {
        $columns = $this->columns();
        $example = [
            'SITE-01',
            'Network',
            'Access Point',
            'Cisco',
            'CW9176I-CFG',
            'India',
            'SN-0001',
            'Access Point',
            '',
            '',
            '',
            '',
            '',
            '',
            '',
            '',
            '',
            '',
            '',
            '',
            '',
        ];

        return response()->streamDownload(function () use ($columns, $example): void {
            $handle = fopen('php://output', 'w');
            if ($handle === false) {
                return;
            }
            fputcsv($handle, $columns);
            fputcsv($handle, $example);
            fclose($handle);
        }, 'nst-asset-import-template.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * @return array{history: ImportHistory, errors: list<array{row: int, field: string|null, message: string}>}
     */
    public function import(UploadedFile $file, User $actor): array
    {
        $history = ImportHistory::query()->create([
            'user_id' => $actor->id,
            'filename' => $file->getClientOriginalName() ?: 'assets.csv',
            'status' => 'processing',
            'started_at' => now(),
        ]);

        $rows = $this->readCsv($file);
        $history->forceFill(['total_rows' => count($rows)])->save();

        $success = 0;
        $errors = [];
        /** @var array<string, int> $seenSerials serial_key => first row number */
        $seenSerials = [];
        /** @var array<string, array<string, int>> $seenByProduct product_id => [serial_key => row] */
        $seenByProduct = [];

        foreach ($rows as $index => $row) {
            $rowNumber = $index + 2;

            try {
                $payload = $this->mapRow($row, $rowNumber, $seenSerials, $seenByProduct);
                $serialKey = mb_strtolower((string) $payload['serial_number']);
                $productId = (int) $payload['product_type_id'];

                DB::transaction(function () use ($payload, $actor): void {
                    $this->assets->create($payload, $actor);
                });

                $seenSerials[$serialKey] = $rowNumber;
                $seenByProduct[$productId][$serialKey] = $rowNumber;
                $success++;
            } catch (ValidationException $exception) {
                $message = collect($exception->errors())->flatten()->first() ?? 'This row could not be imported.';
                $field = array_key_first($exception->errors());
                $errors[] = $this->storeError($history, $rowNumber, is_string($field) ? $field : null, (string) $message, $row);
            } catch (\Throwable) {
                $errors[] = $this->storeError($history, $rowNumber, null, 'This row could not be imported.', $row);
            }
        }

        $history->forceFill([
            'success_rows' => $success,
            'error_rows' => count($errors),
            'status' => count($errors) === 0 ? 'completed' : ($success > 0 ? 'completed_with_errors' : 'failed'),
            'finished_at' => now(),
        ])->save();

        return [
            'history' => $history->fresh(),
            'errors' => $errors,
        ];
    }

    /**
     * @return list<array<string, string>>
     */
    private function readCsv(UploadedFile $file): array
    {
        $path = $file->getRealPath();
        if ($path === false) {
            throw ValidationException::withMessages([
                'file' => 'The CSV file could not be read.',
            ]);
        }

        $handle = fopen($path, 'r');
        if ($handle === false) {
            throw ValidationException::withMessages([
                'file' => 'The CSV file could not be opened.',
            ]);
        }

        $header = fgetcsv($handle);
        if ($header === false) {
            fclose($handle);
            throw ValidationException::withMessages([
                'file' => 'The CSV file is empty.',
            ]);
        }

        $header = array_map(fn ($value) => strtolower(trim((string) $value)), $header);
        $missing = array_values(array_diff($this->requiredColumns(), $header));
        if ($missing !== []) {
            fclose($handle);
            throw ValidationException::withMessages([
                'file' => 'CSV header is missing: '.implode(', ', $missing).'. Download the template and keep the required column names.',
            ]);
        }

        if (in_array('product_number', $header, true)) {
            fclose($handle);
            throw ValidationException::withMessages([
                'file' => 'Do not include product_number. The system fills it from the product type you select with category, brand, and model.',
            ]);
        }

        $allowed = array_flip($this->columns());
        $rows = [];
        while (($data = fgetcsv($handle)) !== false) {
            if ($this->rowEmpty($data)) {
                continue;
            }
            $row = [];
            foreach ($header as $index => $column) {
                if (! isset($allowed[$column])) {
                    continue;
                }
                $row[$column] = trim((string) ($data[$index] ?? ''));
            }
            foreach ($this->columns() as $column) {
                $row[$column] = $row[$column] ?? '';
            }
            $rows[] = $row;
            if (count($rows) > 500) {
                fclose($handle);
                throw ValidationException::withMessages([
                    'file' => 'Import up to 500 rows at a time.',
                ]);
            }
        }

        fclose($handle);

        if ($rows === []) {
            throw ValidationException::withMessages([
                'file' => 'The CSV has a header but no data rows.',
            ]);
        }

        return $rows;
    }

    /**
     * @param  list<string|null>  $data
     */
    private function rowEmpty(array $data): bool
    {
        foreach ($data as $value) {
            if (trim((string) $value) !== '') {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  array<string, string>  $row
     * @param  array<string, int>  $seenSerials
     * @param  array<string, array<string, int>>  $seenByProduct
     * @return array<string, mixed>
     */
    private function mapRow(array $row, int $rowNumber, array $seenSerials, array $seenByProduct): array
    {
        $required = [
            'project_code' => 'project code',
            'category' => 'category',
            'subcategory' => 'subcategory',
            'brand' => 'brand',
            'model' => 'model',
            'location_name' => 'location name',
            'serial_number' => 'serial number',
        ];

        foreach ($required as $field => $label) {
            if (($row[$field] ?? '') === '') {
                throw ValidationException::withMessages([
                    $field => "Row {$rowNumber}: Enter a {$label}.",
                ]);
            }
        }

        $serial = $row['serial_number'];
        $serialKey = mb_strtolower($serial);

        if (isset($seenSerials[$serialKey])) {
            throw ValidationException::withMessages([
                'serial_number' => "Row {$rowNumber}: Serial {$serial} is repeated in this file (also on row {$seenSerials[$serialKey]}).",
            ]);
        }

        $project = Project::query()->where('code', $row['project_code'])->where('status', 'active')->first();
        if (! $project) {
            throw ValidationException::withMessages([
                'project_code' => "Row {$rowNumber}: Project code {$row['project_code']} was not found or is inactive.",
            ]);
        }

        $category = Category::query()->where('name', $row['category'])->where('status', 'active')->first();
        if (! $category) {
            throw ValidationException::withMessages([
                'category' => "Row {$rowNumber}: Category {$row['category']} was not found or is inactive.",
            ]);
        }

        $subcategory = $category->subcategories()
            ->where('name', $row['subcategory'])
            ->where('status', 'active')
            ->first();
        if (! $subcategory) {
            throw ValidationException::withMessages([
                'subcategory' => "Row {$rowNumber}: Subcategory {$row['subcategory']} was not found under {$row['category']}.",
            ]);
        }

        $brand = Manufacturer::query()->where('name', $row['brand'])->where('status', 'active')->first();
        if (! $brand) {
            throw ValidationException::withMessages([
                'brand' => "Row {$rowNumber}: Brand {$row['brand']} was not found or is inactive.",
            ]);
        }

        $model = $brand->equipmentModels()
            ->where('name', $row['model'])
            ->where('status', 'active')
            ->first();
        if (! $model) {
            throw ValidationException::withMessages([
                'model' => "Row {$rowNumber}: Model {$row['model']} was not found under brand {$row['brand']}.",
            ]);
        }

        $productQuery = ProductType::query()
            ->where('status', 'active')
            ->where('category_id', $category->id)
            ->where('subcategory_id', $subcategory->id)
            ->where('manufacturer_id', $brand->id)
            ->where('model_id', $model->id);

        if (($row['product_name'] ?? '') !== '') {
            $productQuery->where('name', $row['product_name']);
        }

        $products = $productQuery->get();
        if ($products->isEmpty()) {
            throw ValidationException::withMessages([
                'model' => "Row {$rowNumber}: No active product type matches that category, brand, and model.",
            ]);
        }
        if ($products->count() > 1) {
            throw ValidationException::withMessages([
                'product_name' => "Row {$rowNumber}: More than one product matches. Enter product_name to choose one.",
            ]);
        }

        $product = $products->first();
        $productId = (int) $product->id;

        if (isset($seenByProduct[$productId][$serialKey])) {
            throw ValidationException::withMessages([
                'serial_number' => "Row {$rowNumber}: Serial {$serial} is repeated for the same product in this file.",
            ]);
        }

        $existsForProduct = Asset::query()
            ->where('product_type_id', $productId)
            ->where(function ($query) use ($serial, $serialKey): void {
                $query->where('serial_unique_key', $serial)
                    ->orWhereRaw('lower(serial_number) = ?', [$serialKey]);
            })
            ->exists();

        if ($existsForProduct) {
            throw ValidationException::withMessages([
                'serial_number' => "Row {$rowNumber}: Serial {$serial} already exists for this product.",
            ]);
        }

        $existsAnywhere = Asset::query()
            ->where('serial_unique_key', $serial)
            ->exists();
        if ($existsAnywhere) {
            throw ValidationException::withMessages([
                'serial_number' => "Row {$rowNumber}: Serial {$serial} is already on another asset.",
            ]);
        }

        $location = Location::query()
            ->where(function ($query) use ($row): void {
                $query->where('name', $row['location_name'])->orWhere('code', $row['location_name']);
            })
            ->where('status', 'active')
            ->first();
        if (! $location) {
            throw ValidationException::withMessages([
                'location_name' => "Row {$rowNumber}: Location {$row['location_name']} was not found or is inactive.",
            ]);
        }

        $statusName = $row['status'] ?? '';
        if ($statusName !== '') {
            $status = AssetStatus::query()
                ->where('is_active', true)
                ->where(function ($query) use ($statusName): void {
                    $query->where('name', $statusName)->orWhere('slug', strtolower(str_replace(' ', '_', $statusName)));
                })
                ->first();
            if (! $status) {
                throw ValidationException::withMessages([
                    'status' => "Row {$rowNumber}: Status {$statusName} was not found.",
                ]);
            }
        } else {
            $status = AssetStatus::query()->where('slug', 'in_stock')->where('is_active', true)->first()
                ?? AssetStatus::query()->where('is_active', true)->orderBy('sort_order')->first();
        }

        if (! $status) {
            throw ValidationException::withMessages([
                'status' => "Row {$rowNumber}: No active asset status is available.",
            ]);
        }

        $customerId = null;
        if (($row['customer_code'] ?? '') !== '') {
            $customer = EndCustomer::query()
                ->where('status', 'active')
                ->where(function ($query) use ($row): void {
                    $query->where('code', $row['customer_code'])->orWhere('name', $row['customer_code']);
                })
                ->orderByRaw('case when code = ? then 0 else 1 end', [$row['customer_code']])
                ->first();
            if (! $customer) {
                throw ValidationException::withMessages([
                    'customer_code' => "Row {$rowNumber}: End customer {$row['customer_code']} was not found.",
                ]);
            }
            $customerId = $customer->id;
        }

        $assignedTo = null;
        if (($row['assigned_email'] ?? '') !== '') {
            $assignee = User::query()->where('email', $row['assigned_email'])->where('is_active', true)->first();
            if (! $assignee) {
                throw ValidationException::withMessages([
                    'assigned_email' => "Row {$rowNumber}: User {$row['assigned_email']} was not found or is inactive.",
                ]);
            }
            $assignedTo = $assignee->id;
        }

        $contractNumber = $row['contract_number'] ?? '';

        return [
            'product_type_id' => $product->id,
            'active_passive' => 'active',
            'project_id' => $project->id,
            'location_id' => $location->id,
            'asset_status_id' => $status->id,
            'serial_number' => $serial,
            'customer_id' => $customerId,
            'contract_number' => $contractNumber !== '' ? $contractNumber : null,
            'assigned_to' => $assignedTo,
            'ip_address' => ($row['ip_address'] ?? '') !== '' ? $row['ip_address'] : null,
            'hostname' => ($row['hostname'] ?? '') !== '' ? $row['hostname'] : null,
            'mac_address' => ($row['mac_address'] ?? '') !== '' ? $row['mac_address'] : null,
            'warranty_start' => ($row['warranty_start'] ?? '') !== '' ? $row['warranty_start'] : null,
            'warranty_end' => ($row['warranty_end'] ?? '') !== '' ? $row['warranty_end'] : null,
            'purchase_date' => ($row['purchase_date'] ?? '') !== '' ? $row['purchase_date'] : null,
            'installation_date' => ($row['installation_date'] ?? '') !== '' ? $row['installation_date'] : null,
            'description' => ($row['description'] ?? '') !== '' ? $row['description'] : null,
            'remarks' => ($row['remarks'] ?? '') !== '' ? $row['remarks'] : null,
            'quantity' => 1,
        ];
    }

    /**
     * @param  array<string, string>  $row
     * @return array{row: int, field: string|null, message: string}
     */
    private function storeError(ImportHistory $history, int $rowNumber, ?string $field, string $message, array $row): array
    {
        ImportError::query()->create([
            'import_history_id' => $history->id,
            'row_number' => $rowNumber,
            'field' => $field,
            'message' => $message,
            'row_data' => $row,
        ]);

        return [
            'row' => $rowNumber,
            'field' => $field,
            'message' => $message,
        ];
    }
}
