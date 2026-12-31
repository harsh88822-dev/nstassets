<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\ImportError;
use App\Models\ImportHistory;
use App\Models\Manufacturer;
use App\Models\ProductType;
use App\Models\Role;
use App\Models\Subcategory;
use App\Models\User;
use App\Services\ProductImportService;
use Database\Seeders\ReferenceDataSeeder;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class ProductImportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([
            RoleAndPermissionSeeder::class,
            ReferenceDataSeeder::class,
        ]);
    }

    public function test_products_can_be_imported_from_csv(): void
    {
        $this->signIn($this->userWithRole('admin'));

        $csv = implode("\n", [
            'category,subcategory,brand,model,status',
            'Network,Switches,Cisco,C9300-IMPORT,active',
            'Network,Switches,Cisco,C9300-IMPORT,active',
        ])."\n";

        $file = UploadedFile::fake()->createWithContent('products.csv', $csv);

        $this->post('/api/v1/product-types/import', ['file' => $file], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('data.success_rows', 1)
            ->assertJsonPath('data.error_rows', 1)
            ->assertJsonPath('data.status', 'completed_with_errors');

        $this->assertSame(1, ProductType::query()->whereHas('equipmentModel', fn ($query) => $query->where('name', 'C9300-IMPORT'))->count());
        $this->assertHistory('products.csv', 'completed_with_errors', 2, 1, 1);
    }

    public function test_a_valid_csv_import_completes_history(): void
    {
        $this->signIn($this->userWithRole('admin'));

        $file = $this->csv('valid-products.csv', [
            'category,subcategory,brand,model,status',
            'Network,Switches,Cisco,C9200-IMPORT,active',
        ]);

        $this->post('/api/v1/product-types/import', ['file' => $file], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('data.status', 'completed')
            ->assertJsonPath('data.success_rows', 1)
            ->assertJsonPath('data.error_rows', 0);

        $this->assertSame(1, ProductType::query()->whereHas('equipmentModel', fn ($query) => $query->where('name', 'C9200-IMPORT'))->count());
        $this->assertHistory('valid-products.csv', 'completed', 1, 1, 0);
    }

    public function test_an_empty_csv_fails_history_and_returns_a_validation_error(): void
    {
        $this->signIn($this->userWithRole('admin'));

        $this->post('/api/v1/product-types/import', [
            'file' => UploadedFile::fake()->createWithContent('empty.csv', ''),
        ], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['file']);

        $this->assertHistory('empty.csv', 'failed', 0, 0, 1, 'The CSV file is empty.');
        $this->assertSame(0, ImportHistory::query()->where('status', 'processing')->count());
    }

    public function test_a_csv_with_missing_headers_fails_history(): void
    {
        $this->signIn($this->userWithRole('admin'));

        $this->post('/api/v1/product-types/import', [
            'file' => $this->csv('missing-headers.csv', [
                'name,sku',
                'Switch,ABC',
            ]),
        ], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['file']);

        $history = $this->assertHistory('missing-headers.csv', 'failed', 0, 0, 1);
        $this->assertStringContainsString('CSV header is missing', (string) ImportError::query()->where('import_history_id', $history->id)->value('message'));
    }

    public function test_a_csv_with_headers_but_no_data_rows_fails_history(): void
    {
        $this->signIn($this->userWithRole('admin'));

        $this->post('/api/v1/product-types/import', [
            'file' => $this->csv('headers-only.csv', [
                'category,subcategory,brand,model,status',
            ]),
        ], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['file']);

        $this->assertHistory('headers-only.csv', 'failed', 0, 0, 1, 'The CSV has a header but no data rows.');
    }

    public function test_a_csv_over_500_rows_fails_history(): void
    {
        $this->signIn($this->userWithRole('admin'));

        $lines = ['category,subcategory,brand,model,status'];
        for ($index = 1; $index <= 501; $index++) {
            $lines[] = 'Network,Switches,Cisco,MODEL-'.$index.',active';
        }

        $this->post('/api/v1/product-types/import', [
            'file' => $this->csv('too-many.csv', $lines),
        ], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['file']);

        $this->assertHistory('too-many.csv', 'failed', 0, 0, 1, 'Import up to 500 rows at a time.');
        $this->assertSame(0, ProductType::query()->whereHas('equipmentModel', fn ($query) => $query->where('name', 'like', 'MODEL-%'))->count());
    }

    public function test_mixed_valid_and_invalid_rows_keep_successful_products(): void
    {
        $this->signIn($this->userWithRole('admin'));

        $this->post('/api/v1/product-types/import', [
            'file' => $this->csv('mixed.csv', [
                'category,subcategory,brand,model,status',
                'Network,Switches,Cisco,C9400-IMPORT,active',
                'Network,Switches,Cisco,,active',
                'Network,Routers,Cisco,ISR-IMPORT,active',
            ]),
        ], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('data.status', 'completed_with_errors')
            ->assertJsonPath('data.success_rows', 2)
            ->assertJsonPath('data.error_rows', 1);

        $this->assertSame(1, ProductType::query()->whereHas('equipmentModel', fn ($query) => $query->where('name', 'C9400-IMPORT'))->count());
        $this->assertSame(1, ProductType::query()->whereHas('equipmentModel', fn ($query) => $query->where('name', 'ISR-IMPORT'))->count());
        $this->assertHistory('mixed.csv', 'completed_with_errors', 3, 2, 1);
        $this->assertSame(1, ImportError::query()->count());
    }

    public function test_duplicate_brand_and_model_rows_are_rejected(): void
    {
        $this->signIn($this->userWithRole('admin'));
        $category = Category::query()->create(['name' => 'Network', 'status' => 'active']);
        $subcategory = $category->subcategories()->create(['name' => 'Switches', 'status' => 'active']);
        $manufacturer = Manufacturer::query()->create(['name' => 'Cisco', 'status' => 'active']);
        $this->postJson('/api/v1/product-types', [
            'category_id' => $category->id,
            'subcategory_id' => $subcategory->id,
            'manufacturer_id' => $manufacturer->id,
            'model' => 'C9500-IMPORT',
            'status' => 'active',
        ])->assertCreated();

        $this->post('/api/v1/product-types/import', [
            'file' => $this->csv('duplicate.csv', [
                'category,subcategory,brand,model,status',
                'Network,Switches,Cisco,C9500-IMPORT,active',
            ]),
        ], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('data.status', 'failed')
            ->assertJsonPath('data.success_rows', 0)
            ->assertJsonPath('data.error_rows', 1);

        $this->assertSame(1, ProductType::query()->whereHas('equipmentModel', fn ($query) => $query->where('name', 'C9500-IMPORT'))->count());
        $this->assertHistory('duplicate.csv', 'failed', 1, 0, 1, 'This brand and model already belong to another product.');
    }

    public function test_import_matches_existing_catalog_names_without_regard_to_case(): void
    {
        $this->signIn($this->userWithRole('admin'));
        $category = Category::query()->create(['name' => 'Network', 'status' => 'active']);
        $category->subcategories()->create(['name' => 'Switches', 'status' => 'active']);
        Manufacturer::query()->create(['name' => 'Cisco', 'status' => 'active']);

        $this->post('/api/v1/product-types/import', [
            'file' => $this->csv('case.csv', [
                'category,subcategory,brand,model,status',
                'network,switches,cisco,c9600-import,active',
            ]),
        ], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('data.success_rows', 1);

        $this->assertSame(1, Category::query()->whereRaw('lower(name) = ?', ['network'])->count());
        $this->assertSame(1, Subcategory::query()->whereRaw('lower(name) = ?', ['switches'])->count());
        $this->assertSame(1, Manufacturer::query()->whereRaw('lower(name) = ?', ['cisco'])->count());
        $product = ProductType::query()->with(['category', 'subcategory', 'manufacturer', 'equipmentModel'])
            ->whereHas('equipmentModel', fn ($query) => $query->where('name', 'c9600-import'))
            ->firstOrFail();
        $this->assertSame($category->id, $product->category_id);
        $this->assertSame('Cisco', $product->manufacturer?->name);
        $this->assertSame('c9600-import', $product->equipmentModel?->name);
    }

    public function test_import_reuses_soft_deleted_catalog_values(): void
    {
        $this->signIn($this->userWithRole('admin'));
        $category = Category::query()->create(['name' => 'Wireless', 'status' => 'active']);
        $subcategory = $category->subcategories()->create(['name' => 'Access Points', 'status' => 'active']);
        $manufacturer = Manufacturer::query()->create(['name' => 'Aruba', 'status' => 'active']);
        $category->delete();
        $subcategory->delete();
        $manufacturer->delete();

        $this->post('/api/v1/product-types/import', [
            'file' => $this->csv('restore.csv', [
                'category,subcategory,brand,model,status',
                'Wireless,Access Points,Aruba,AP-IMPORT,active',
            ]),
        ], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('data.success_rows', 1);

        $this->assertSame(1, Category::withTrashed()->where('name', 'Wireless')->count());
        $this->assertSame(1, Manufacturer::withTrashed()->where('name', 'Aruba')->count());
        $this->assertFalse(Category::withTrashed()->where('name', 'Wireless')->firstOrFail()->trashed());
        $this->assertFalse(Manufacturer::withTrashed()->where('name', 'Aruba')->firstOrFail()->trashed());
        $this->assertSame($category->id, ProductType::query()->whereHas('equipmentModel', fn ($query) => $query->where('name', 'AP-IMPORT'))->firstOrFail()->category_id);
    }

    public function test_an_unreadable_csv_fails_history(): void
    {
        $actor = $this->userWithRole('admin');
        $file = \Mockery::mock(UploadedFile::class);
        $file->shouldReceive('getClientOriginalName')->andReturn('unreadable.csv');
        $file->shouldReceive('getRealPath')->andReturn(false);

        try {
            app(ProductImportService::class)->import($file, $actor);
            $this->fail('The unreadable CSV should fail validation.');
        } catch (\Illuminate\Validation\ValidationException $exception) {
            $this->assertSame('The CSV file could not be read.', $exception->errors()['file'][0]);
        }

        $this->assertHistory('unreadable.csv', 'failed', 0, 0, 1, 'The CSV file could not be read.');
        $this->assertSame(0, ImportHistory::query()->where('status', 'processing')->count());
    }

    /**
     * @param  list<string>  $lines
     */
    private function csv(string $filename, array $lines): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($filename, implode("\n", $lines)."\n");
    }

    private function assertHistory(
        string $filename,
        string $status,
        int $totalRows,
        int $successRows,
        int $errorRows,
        ?string $message = null,
    ): ImportHistory {
        $history = ImportHistory::query()->where('filename', $filename)->latest('id')->firstOrFail();
        $this->assertSame($status, $history->status);
        $this->assertSame($totalRows, $history->total_rows);
        $this->assertSame($successRows, $history->success_rows);
        $this->assertSame($errorRows, $history->error_rows);
        $this->assertNotNull($history->started_at);
        $this->assertNotNull($history->finished_at);
        $this->assertNotSame('processing', $history->status);

        if ($message !== null) {
            $this->assertSame($message, ImportError::query()->where('import_history_id', $history->id)->value('message'));
        }

        return $history;
    }

    private function userWithRole(string $slug): User
    {
        $user = User::factory()->create();
        $role = Role::query()->where('slug', $slug)->firstOrFail();
        $user->roles()->attach($role->id);

        return $user;
    }

    private function signIn(User $user): void
    {
        $this->postJson('/api/v1/auth/login', [
            'email' => $user->email,
            'password' => 'password',
        ])->assertOk();
    }
}
