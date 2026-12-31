<?php

namespace App\Services;

use App\Catalog\CatalogRegistry;
use App\Models\Category;
use App\Models\ImportError;
use App\Models\ImportHistory;
use App\Models\Manufacturer;
use App\Models\ProductType;
use App\Models\Subcategory;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProductImportService
{
    /**
     * @return list<string>
     */
    public function requiredColumns(): array
    {
        return ['category', 'subcategory', 'brand', 'model'];
    }

    /**
     * @return list<string>
     */
    public function optionalColumns(): array
    {
        return ['status'];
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
        $example = ['Network', 'Switches', 'Cisco', 'C9300L-48UXG-4X-A', 'active'];

        return response()->streamDownload(function () use ($columns, $example): void {
            $handle = fopen('php://output', 'w');
            if ($handle === false) {
                return;
            }
            fputcsv($handle, $columns);
            fputcsv($handle, $example);
            fclose($handle);
        }, 'nst-product-import-template.csv', [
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
            'filename' => $file->getClientOriginalName() ?: 'products.csv',
            'status' => 'processing',
            'started_at' => now(),
        ]);

        try {
            $rows = $this->readCsv($file);
            $history->forceFill(['total_rows' => count($rows)])->save();

            $success = 0;
            $errors = [];

            foreach ($rows as $index => $row) {
                $rowNumber = $index + 2;

                try {
                    $this->createProduct($row, $actor);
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
        } catch (ValidationException $exception) {
            $this->failHistory($history, $this->validationMessage($exception));
            throw $exception;
        } catch (\Throwable $exception) {
            $this->failHistory($history, 'The CSV file could not be imported.');
            throw $exception;
        }
    }

    /**
     * @param  array<string, string>  $row
     */
    private function createProduct(array $row, User $actor): void
    {
        foreach ($this->requiredColumns() as $column) {
            if (($row[$column] ?? '') === '') {
                throw ValidationException::withMessages([
                    $column => 'Enter the '.$column.'.',
                ]);
            }
        }

        $status = strtolower($row['status'] !== '' ? $row['status'] : 'active');
        if (! in_array($status, ['active', 'inactive'], true)) {
            throw ValidationException::withMessages([
                'status' => 'Status must be active or inactive.',
            ]);
        }

        DB::transaction(function () use ($row, $status, $actor): void {
            $category = $this->category($row['category'], $actor);
            $subcategory = $this->subcategory($category, $row['subcategory'], $actor);
            $brand = $this->brand($row['brand'], $actor);
            $definition = CatalogRegistry::get('product-types');
            $data = [
                'category_id' => $category->id,
                'subcategory_id' => $subcategory->id,
                'manufacturer_id' => $brand->id,
                'model' => $row['model'],
                'status' => $status,
            ];
            $data = $definition['prepare']($data, null);
            $data = $definition['creating']($data);

            $product = new ProductType;
            $product->fill(collect($data)->only($product->getFillable())->all());
            $product->created_by = $actor->id;
            $product->updated_by = $actor->id;
            $product->save();
        });
    }

    private function category(string $name, User $actor): Category
    {
        $existing = Category::query()->whereRaw('lower(name) = ?', [mb_strtolower($name)])->first();
        if ($existing) {
            return $existing;
        }

        $trashed = Category::onlyTrashed()->whereRaw('lower(name) = ?', [mb_strtolower($name)])->orderByDesc('id')->first();
        if ($trashed) {
            $trashed->restore();

            return $trashed;
        }

        $category = Category::query()->create([
            'name' => $name,
            'status' => 'active',
        ]);
        $category->forceFill(['created_by' => $actor->id, 'updated_by' => $actor->id])->save();

        return $category;
    }

    private function subcategory(Category $category, string $name, User $actor): Subcategory
    {
        $existing = Subcategory::query()
            ->where('category_id', $category->id)
            ->whereRaw('lower(name) = ?', [mb_strtolower($name)])
            ->first();
        if ($existing) {
            return $existing;
        }

        $trashed = Subcategory::onlyTrashed()
            ->where('category_id', $category->id)
            ->whereRaw('lower(name) = ?', [mb_strtolower($name)])
            ->orderByDesc('id')
            ->first();
        if ($trashed) {
            $trashed->restore();

            return $trashed;
        }

        $subcategory = Subcategory::query()->create([
            'category_id' => $category->id,
            'name' => $name,
            'status' => 'active',
        ]);
        $subcategory->forceFill(['created_by' => $actor->id, 'updated_by' => $actor->id])->save();

        return $subcategory;
    }

    private function brand(string $name, User $actor): Manufacturer
    {
        $existing = Manufacturer::query()->whereRaw('lower(name) = ?', [mb_strtolower($name)])->first();
        if ($existing) {
            return $existing;
        }

        $trashed = Manufacturer::onlyTrashed()->whereRaw('lower(name) = ?', [mb_strtolower($name)])->orderByDesc('id')->first();
        if ($trashed) {
            $trashed->restore();

            return $trashed;
        }

        $brand = Manufacturer::query()->create([
            'name' => $name,
            'status' => 'active',
        ]);
        $brand->forceFill(['created_by' => $actor->id, 'updated_by' => $actor->id])->save();

        return $brand;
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

    private function failHistory(ImportHistory $history, string $message): void
    {
        if ($history->status !== 'processing') {
            return;
        }

        $this->storeError($history, 0, 'file', $message, []);
        $history->forceFill([
            'status' => 'failed',
            'error_rows' => max(1, (int) $history->error_rows),
            'finished_at' => now(),
        ])->save();
    }

    private function validationMessage(ValidationException $exception): string
    {
        $message = collect($exception->errors())->flatten()->first();

        return is_string($message) && $message !== '' ? $message : 'The CSV file could not be imported.';
    }
}
