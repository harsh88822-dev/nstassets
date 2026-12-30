<?php

namespace App\Services;

use App\Models\Category;
use App\Models\Customer;
use App\Models\CustomerPo;
use App\Models\EndCustomer;
use App\Models\ImportError;
use App\Models\ImportHistory;
use App\Models\ProductType;
use App\Models\Project;
use App\Models\Subcategory;
use App\Models\User;
use App\Support\XlsxWorkbook;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CustomerPoImportService
{
    public function __construct(private readonly CustomerPoService $orders) {}

    /**
     * @return list<string>
     */
    public function columns(): array
    {
        return [
            'PO number',
            'Purchase order date',
            'Tender No',
            'Tender description',
            'Customer',
            'Customer contact person',
            'Customer email',
            'Customer phone',
            'End customer',
            'End customer contact person',
            'End customer email',
            'End customer phone',
            'Project',
            'Category',
            'Sub category',
            'Product',
            'Active or Passive',
            'Description',
            'Qty',
            'Unit price',
        ];
    }

    /**
     * @return list<string>
     */
    public function requiredKeys(): array
    {
        return [
            'po_number',
            'purchase_order_date',
            'customer',
            'end_customer',
            'project',
            'category',
            'sub_category',
            'product',
            'active_or_passive',
            'qty',
            'unit_price',
        ];
    }

    public function template(): StreamedResponse
    {
        $path = tempnam(sys_get_temp_dir(), 'cpo');
        if ($path === false) {
            throw ValidationException::withMessages([
                'file' => 'The Excel template could not be created.',
            ]);
        }

        $xlsx = $path.'.xlsx';
        @unlink($path);

        XlsxWorkbook::write($xlsx, [
            [
                'name' => 'Customer PO',
                'rows' => [
                    $this->columns(),
                    [
                        'PO-1001',
                        '23/12/2026',
                        'TND-88',
                        'Supply of network equipment',
                        'CPWD',
                        '',
                        '',
                        '',
                        'SITE',
                        '',
                        '',
                        '',
                        'Metro',
                        'Network',
                        'Switches',
                        'Switch',
                        'Active',
                        'Switch supply',
                        '1',
                        '1000',
                    ],
                ],
            ],
            [
                'name' => 'Instructions',
                'rows' => [
                    ['How to fill this sheet'],
                    ['Keep the column names on the Customer PO sheet. Do not rename them.'],
                    ['Each row is one product line. Use the same PO number on every line that belongs to that Customer PO.'],
                    ['PO number, purchase order date, customer, end customer, project, and the product line details must match across those rows.'],
                    ['Enter the purchase order date as dd/mm/yyyy.'],
                    ['Customer, end customer, project, category, and sub category must already exist in NST Assets. Enter the customer, end customer, or project name.'],
                    ['Enter the product name. The product must already exist in the selected category and sub category.'],
                    ['Active or Passive is required on every product line. Enter Active or Passive.'],
                    ['Leave contact person, email, and phone blank to use the saved customer or end customer details.'],
                    ['Tender No, tender description, and line description can be left blank.'],
                    ['You can also add a Customer PO manually from Add Customer PO.'],
                ],
            ],
        ]);

        return response()->streamDownload(function () use ($xlsx): void {
            readfile($xlsx);
            @unlink($xlsx);
        }, 'nst-customer-po-template.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    /**
     * @return array{history: ImportHistory, errors: list<array{row: int, field: string|null, message: string}>, imported_pos: int}
     */
    public function import(UploadedFile $file, User $actor): array
    {
        $history = ImportHistory::query()->create([
            'user_id' => $actor->id,
            'filename' => $file->getClientOriginalName() ?: 'customer-pos.xlsx',
            'status' => 'processing',
            'started_at' => now(),
        ]);

        $rows = $this->readRows($file);
        $history->forceFill(['total_rows' => count($rows)])->save();

        $groups = [];
        foreach ($rows as $row) {
            $poNumber = $row['values']['po_number'];
            $groups[$poNumber !== '' ? $poNumber : '__row_'.$row['number']][] = $row;
        }

        $successRows = 0;
        $importedPos = 0;
        $errors = [];

        foreach ($groups as $group) {
            try {
                $payload = $this->payloadForGroup($group);
                DB::transaction(function () use ($payload, $actor): void {
                    $this->orders->create($payload, $actor);
                });
                $successRows += count($group);
                $importedPos++;
            } catch (ValidationException $exception) {
                $message = collect($exception->errors())->flatten()->first() ?? 'This Customer PO could not be imported.';
                $field = array_key_first($exception->errors());
                foreach ($group as $row) {
                    $errors[] = $this->storeError(
                        $history,
                        $row['number'],
                        is_string($field) ? $field : null,
                        (string) $message,
                        $row['values'],
                    );
                }
            } catch (\Throwable) {
                foreach ($group as $row) {
                    $errors[] = $this->storeError($history, $row['number'], null, 'This Customer PO could not be imported.', $row['values']);
                }
            }
        }

        $history->forceFill([
            'success_rows' => $successRows,
            'error_rows' => count($errors),
            'status' => count($errors) === 0 ? 'completed' : ($successRows > 0 ? 'completed_with_errors' : 'failed'),
            'finished_at' => now(),
        ])->save();

        return [
            'history' => $history->fresh(),
            'errors' => $errors,
            'imported_pos' => $importedPos,
        ];
    }

    /**
     * @return list<array{number: int, values: array<string, string>}>
     */
    private function readRows(UploadedFile $file): array
    {
        $path = $file->getRealPath();
        if ($path === false) {
            throw ValidationException::withMessages([
                'file' => 'The Excel file could not be read.',
            ]);
        }

        $sheet = XlsxWorkbook::read($path, 'Customer PO');
        if ($sheet === []) {
            throw ValidationException::withMessages([
                'file' => 'The Excel file is empty.',
            ]);
        }

        $headerRow = array_shift($sheet);
        $header = array_map(fn (string $value) => $this->key($value), $headerRow['values']);
        $missing = array_values(array_diff($this->requiredKeys(), $header));
        if (in_array('project', $missing, true) && in_array('project_code', $header, true)) {
            $missing = array_values(array_diff($missing, ['project']));
        }
        if (in_array('product', $missing, true) && in_array('product_hsn', $header, true)) {
            $missing = array_values(array_diff($missing, ['product']));
        }
        if ($missing !== []) {
            throw ValidationException::withMessages([
                'file' => 'The Excel header is missing required columns. Download the template and keep the column names.',
            ]);
        }

        $rows = [];
        foreach ($sheet as $line) {
            if ($this->rowEmpty($line['values'])) {
                continue;
            }
            $values = [];
            foreach ($header as $index => $column) {
                if ($column === '') {
                    continue;
                }
                $values[$column] = trim((string) ($line['values'][$index] ?? ''));
            }
            foreach ($this->requiredKeys() as $column) {
                $values[$column] = $values[$column] ?? '';
            }
            if ($values['product'] === '' && ($values['product_hsn'] ?? '') !== '') {
                $values['product'] = $values['product_hsn'];
            }
            foreach (['tender_no', 'tender_description', 'customer_contact_person', 'customer_email', 'customer_phone', 'end_customer_contact_person', 'end_customer_email', 'end_customer_phone', 'description'] as $column) {
                $values[$column] = $values[$column] ?? '';
            }
            $rows[] = ['number' => $line['number'], 'values' => $values];
            if (count($rows) > 500) {
                throw ValidationException::withMessages([
                    'file' => 'Import up to 500 product lines at a time.',
                ]);
            }
        }

        if ($rows === []) {
            throw ValidationException::withMessages([
                'file' => 'The Excel sheet has a header but no product lines.',
            ]);
        }

        return $rows;
    }

    /**
     * @param  list<array{number: int, values: array<string, string>}>  $group
     * @return array<string, mixed>
     */
    private function payloadForGroup(array $group): array
    {
        $first = $group[0];
        $header = $this->headerFromRow($first['values'], $first['number']);

        foreach (array_slice($group, 1) as $row) {
            $next = $this->headerFromRow($row['values'], $row['number']);
            foreach (['purchase_order_date', 'tender_no', 'tender_description', 'customer_id', 'end_customer_id', 'project_id', 'customer_contact_person', 'customer_email', 'customer_phone', 'end_customer_contact_person', 'end_customer_email', 'end_customer_phone'] as $field) {
                if (($header[$field] ?? null) !== ($next[$field] ?? null)) {
                    throw ValidationException::withMessages([
                        'po_number' => 'Row '.$row['number'].': Every line for PO '.$header['purchase_order_number'].' must use the same customer, end customer, project, date, and tender details.',
                    ]);
                }
            }
        }

        if (CustomerPo::query()->where('purchase_order_number', $header['purchase_order_number'])->exists()) {
            throw ValidationException::withMessages([
                'purchase_order_number' => 'PO '.$header['purchase_order_number'].' is already saved.',
            ]);
        }

        $items = [];
        foreach ($group as $row) {
            $items[] = $this->itemFromRow($row['values'], $row['number']);
        }

        return [...$header, 'items' => $items];
    }

    /**
     * @param  array<string, string>  $row
     * @return array<string, mixed>
     */
    private function headerFromRow(array $row, int $rowNumber): array
    {
        foreach ([
            'po_number' => 'PO number',
            'purchase_order_date' => 'purchase order date',
            'customer' => 'customer',
            'end_customer' => 'end customer',
            'project' => 'project',
        ] as $field => $label) {
            if ($field === 'project' && ($row['project'] ?? '') === '' && ($row['project_code'] ?? '') !== '') {
                continue;
            }
            if (($row[$field] ?? '') === '') {
                throw ValidationException::withMessages([
                    $field => 'Row '.$rowNumber.': Enter the '.$label.'.',
                ]);
            }
        }

        $customer = $this->findParty(Customer::query(), $row['customer']);
        if (! $customer) {
            throw ValidationException::withMessages([
                'customer' => 'Row '.$rowNumber.': Customer '.$row['customer'].' was not found.',
            ]);
        }

        $endCustomer = $this->findParty(EndCustomer::query(), $row['end_customer']);
        if (! $endCustomer) {
            throw ValidationException::withMessages([
                'end_customer' => 'Row '.$rowNumber.': End customer '.$row['end_customer'].' was not found.',
            ]);
        }

        $project = $this->findProject($row, $rowNumber);

        if (($row['customer_email'] ?? '') !== '' && ! filter_var($row['customer_email'], FILTER_VALIDATE_EMAIL)) {
            throw ValidationException::withMessages([
                'customer_email' => 'Row '.$rowNumber.': Enter a valid customer email address.',
            ]);
        }
        if (($row['end_customer_email'] ?? '') !== '' && ! filter_var($row['end_customer_email'], FILTER_VALIDATE_EMAIL)) {
            throw ValidationException::withMessages([
                'end_customer_email' => 'Row '.$rowNumber.': Enter a valid end customer email address.',
            ]);
        }

        return [
            'purchase_order_number' => $row['po_number'],
            'purchase_order_date' => $this->date($row['purchase_order_date'], $rowNumber),
            'tender_no' => $row['tender_no'] !== '' ? $row['tender_no'] : null,
            'tender_description' => $row['tender_description'] !== '' ? $row['tender_description'] : null,
            'customer_id' => $customer->id,
            'customer_contact_person' => $row['customer_contact_person'] !== '' ? $row['customer_contact_person'] : null,
            'customer_email' => $row['customer_email'] !== '' ? $row['customer_email'] : null,
            'customer_phone' => $row['customer_phone'] !== '' ? $row['customer_phone'] : null,
            'end_customer_id' => $endCustomer->id,
            'end_customer_contact_person' => $row['end_customer_contact_person'] !== '' ? $row['end_customer_contact_person'] : null,
            'end_customer_email' => $row['end_customer_email'] !== '' ? $row['end_customer_email'] : null,
            'end_customer_phone' => $row['end_customer_phone'] !== '' ? $row['end_customer_phone'] : null,
            'project_id' => $project->id,
        ];
    }

    /**
     * @param  array<string, string>  $row
     * @return array<string, mixed>
     */
    private function itemFromRow(array $row, int $rowNumber): array
    {
        foreach ([
            'category' => 'category',
            'sub_category' => 'sub category',
            'product' => 'product',
            'active_or_passive' => 'Active or Passive',
            'qty' => 'quantity',
            'unit_price' => 'unit price',
        ] as $field => $label) {
            if (($row[$field] ?? '') === '') {
                throw ValidationException::withMessages([
                    $field => 'Row '.$rowNumber.': Enter the '.$label.'.',
                ]);
            }
        }

        $category = Category::query()->whereRaw('LOWER(name) = ?', [mb_strtolower($row['category'])])->where('status', 'active')->first();
        if (! $category) {
            throw ValidationException::withMessages([
                'category' => 'Row '.$rowNumber.': Category '.$row['category'].' was not found.',
            ]);
        }

        $subcategory = Subcategory::query()
            ->where('category_id', $category->id)
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($row['sub_category'])])
            ->where('status', 'active')
            ->first();
        if (! $subcategory) {
            throw ValidationException::withMessages([
                'sub_category' => 'Row '.$rowNumber.': Sub category '.$row['sub_category'].' was not found in '.$category->name.'.',
            ]);
        }

        $productName = mb_strtolower($row['product']);
        $matches = ProductType::query()
            ->where('status', 'active')
            ->where('category_id', $category->id)
            ->where('subcategory_id', $subcategory->id)
            ->where(function ($query) use ($productName): void {
                $query->whereRaw('LOWER(name) = ?', [$productName])
                    ->orWhereRaw('LOWER(product_number) = ?', [$productName])
                    ->orWhereHas('equipmentModel', fn ($model) => $model->whereRaw('LOWER(name) = ?', [$productName]));
            })
            ->get();
        if ($matches->count() > 1) {
            throw ValidationException::withMessages([
                'product' => 'Row '.$rowNumber.': More than one product matches '.$row['product'].' in '.$category->name.' / '.$subcategory->name.'.',
            ]);
        }
        $product = $matches->first();
        if (! $product) {
            throw ValidationException::withMessages([
                'product' => 'Row '.$rowNumber.': Product '.$row['product'].' was not found in '.$category->name.' / '.$subcategory->name.'.',
            ]);
        }

        $activePassive = strtolower($row['active_or_passive']);
        if (! in_array($activePassive, ['active', 'passive'], true)) {
            throw ValidationException::withMessages([
                'active_or_passive' => 'Row '.$rowNumber.': Select Active or Passive.',
            ]);
        }

        if (! is_numeric($row['qty']) || (float) $row['qty'] <= 0) {
            throw ValidationException::withMessages([
                'qty' => 'Row '.$rowNumber.': Enter a quantity greater than 0.',
            ]);
        }

        if (! is_numeric($row['unit_price']) || (float) $row['unit_price'] < 0) {
            throw ValidationException::withMessages([
                'unit_price' => 'Row '.$rowNumber.': Enter a unit price of 0 or more.',
            ]);
        }

        return [
            'category_id' => $category->id,
            'subcategory_id' => $subcategory->id,
            'product_type_id' => $product->id,
            'active_passive' => $activePassive,
            'description' => $row['description'] !== '' ? $row['description'] : null,
            'qty' => $row['qty'],
            'unit_price' => $row['unit_price'],
        ];
    }

    private function date(string $value, int $rowNumber): string
    {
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
            'purchase_order_date' => 'Row '.$rowNumber.': Enter the purchase order date as dd/mm/yyyy.',
        ]);
    }

    /**
     * @param  list<string>  $values
     */
    private function rowEmpty(array $values): bool
    {
        foreach ($values as $value) {
            if (trim($value) !== '') {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  \Illuminate\Database\Eloquent\Builder<\Illuminate\Database\Eloquent\Model>  $query
     */
    /**
     * @param  array<string, string>  $row
     */
    private function findProject(array $row, int $rowNumber): Project
    {
        $name = trim($row['project'] ?? '');
        if ($name !== '') {
            $matches = Project::query()
                ->where('status', 'active')
                ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
                ->get();
            if ($matches->count() > 1) {
                throw ValidationException::withMessages([
                    'project' => 'Row '.$rowNumber.': More than one project is named '.$name.'.',
                ]);
            }
            $project = $matches->first();
            if (! $project) {
                throw ValidationException::withMessages([
                    'project' => 'Row '.$rowNumber.': Project '.$name.' was not found.',
                ]);
            }

            return $project;
        }

        $code = trim($row['project_code'] ?? '');
        $project = Project::query()->where('code', $code)->where('status', 'active')->first();
        if (! $project) {
            throw ValidationException::withMessages([
                'project_code' => 'Row '.$rowNumber.': Project code '.$code.' was not found.',
            ]);
        }

        return $project;
    }

    private function findParty($query, string $value): ?\Illuminate\Database\Eloquent\Model
    {
        return $query->where('status', 'active')
            ->where(function ($inner) use ($value): void {
                $inner->where('code', $value)->orWhere('name', $value);
            })
            ->orderByRaw('case when code = ? then 0 else 1 end', [$value])
            ->first();
    }

    private function key(string $header): string
    {
        $key = strtolower(trim($header));
        $key = preg_replace('/[^a-z0-9]+/', '_', $key) ?? '';
        $key = trim($key, '_');

        return match ($key) {
            'customer_code' => 'customer',
            'end_customer_code' => 'end_customer',
            default => $key,
        };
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
