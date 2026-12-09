<?php

namespace Tests\Feature;

use App\Models\Asset;
use App\Models\Category;
use App\Models\Location;
use App\Models\Manufacturer;
use App\Models\ProductType;
use App\Models\Project;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\ReferenceDataSeeder;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class AssetImportTest extends TestCase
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

    public function test_template_can_be_downloaded_without_product_number(): void
    {
        $this->signIn($this->userWithRole('admin'));

        $csv = $this->get('/api/v1/assets/import/template')
            ->assertOk()
            ->streamedContent();

        $this->assertStringContainsString('project_code,category,subcategory,brand,model,location_name,serial_number', $csv);
        $this->assertStringNotContainsString('product_number', $csv);
    }

    public function test_assets_can_be_imported_from_csv(): void
    {
        $this->signIn($this->userWithRole('admin'));
        $product = $this->productType('Network', 'AP', 'Cisco', 'CW9176', 'Access Point');
        Project::query()->create(['name' => 'Site A', 'code' => 'SITE-A', 'status' => 'active']);
        Location::query()->create(['type' => 'country', 'name' => 'India', 'status' => 'active']);

        $csv = implode("\n", [
            'project_code,category,subcategory,brand,model,location_name,serial_number,product_name,status,customer_code,contract_number,assigned_email,ip_address,hostname,mac_address,warranty_start,warranty_end,purchase_date,installation_date,description,remarks',
            'SITE-A,Network,AP,Cisco,CW9176,India,SN-IMPORT-1,,,,,,,,,,,,,,,',
            'SITE-A,Network,AP,Cisco,CW9176,India,SN-IMPORT-2,,,,,,,,,,,,,,,',
        ])."\n";

        $file = UploadedFile::fake()->createWithContent('assets.csv', $csv);

        $this->post('/api/v1/assets/import', ['file' => $file], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('data.success_rows', 2)
            ->assertJsonPath('data.error_rows', 0);

        $this->assertDatabaseHas('assets', [
            'serial_number' => 'SN-IMPORT-1',
            'product_type_id' => $product->id,
        ]);
        $this->assertDatabaseHas('assets', ['serial_number' => 'SN-IMPORT-2']);
    }

    public function test_duplicate_serial_in_file_is_rejected_for_same_product(): void
    {
        $this->signIn($this->userWithRole('admin'));
        $this->productType('Network', 'AP', 'Cisco', 'CW9176', 'Access Point');
        Project::query()->create(['name' => 'Site A', 'code' => 'SITE-A', 'status' => 'active']);
        Location::query()->create(['type' => 'country', 'name' => 'India', 'status' => 'active']);

        $csv = implode("\n", [
            'project_code,category,subcategory,brand,model,location_name,serial_number',
            'SITE-A,Network,AP,Cisco,CW9176,India,SN-DUP',
            'SITE-A,Network,AP,Cisco,CW9176,India,SN-DUP',
        ])."\n";

        $file = UploadedFile::fake()->createWithContent('dup.csv', $csv);

        $result = $this->post('/api/v1/assets/import', ['file' => $file], ['Accept' => 'application/json'])
            ->assertOk()
            ->json('data');

        $this->assertSame(1, $result['success_rows']);
        $this->assertSame(1, $result['error_rows']);
        $this->assertStringContainsString('repeated', $result['errors'][0]['message']);
        $this->assertSame(1, Asset::query()->where('serial_number', 'SN-DUP')->count());
    }

    public function test_existing_serial_for_same_product_is_rejected(): void
    {
        $this->signIn($this->userWithRole('admin'));
        $product = $this->productType('Network', 'AP', 'Cisco', 'CW9176', 'Access Point');
        $project = Project::query()->create(['name' => 'Site A', 'code' => 'SITE-A', 'status' => 'active']);
        $location = Location::query()->create(['type' => 'country', 'name' => 'India', 'status' => 'active']);

        Asset::query()->create([
            'asset_code' => 'AST-2026-000099',
            'qr_reference' => 'QR-AST-2026-000099',
            'product_type_id' => $product->id,
            'project_id' => $project->id,
            'category_id' => $product->category_id,
            'subcategory_id' => $product->subcategory_id,
            'manufacturer_id' => $product->manufacturer_id,
            'model_id' => $product->model_id,
            'location_id' => $location->id,
            'asset_status_id' => \App\Models\AssetStatus::query()->where('slug', 'in_stock')->value('id'),
            'serial_number' => 'SN-EXIST',
            'serial_unique_key' => 'SN-EXIST',
        ]);

        $csv = implode("\n", [
            'project_code,category,subcategory,brand,model,location_name,serial_number',
            'SITE-A,Network,AP,Cisco,CW9176,India,SN-EXIST',
        ])."\n";

        $file = UploadedFile::fake()->createWithContent('exist.csv', $csv);

        $this->post('/api/v1/assets/import', ['file' => $file], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('data.success_rows', 0)
            ->assertJsonPath('data.error_rows', 1);
    }

    private function productType(string $category, string $subcategory, string $brand, string $model, string $name): ProductType
    {
        $categoryRecord = Category::query()->create(['name' => $category, 'status' => 'active']);
        $subcategoryRecord = $categoryRecord->subcategories()->create(['name' => $subcategory, 'status' => 'active']);
        $manufacturer = Manufacturer::query()->create(['name' => $brand, 'status' => 'active']);
        $modelRecord = $manufacturer->equipmentModels()->create(['name' => $model, 'status' => 'active']);

        return ProductType::query()->create([
            'product_number' => 'PRD-'.str_pad((string) random_int(1, 999999), 6, '0', STR_PAD_LEFT),
            'name' => $name,
            'category_id' => $categoryRecord->id,
            'subcategory_id' => $subcategoryRecord->id,
            'manufacturer_id' => $manufacturer->id,
            'model_id' => $modelRecord->id,
            'status' => 'active',
        ]);
    }

    private function signIn(User $user): void
    {
        $this->app['auth']->forgetGuards();
        $this->postJson('/api/v1/auth/login', [
            'email' => $user->email,
            'password' => 'password',
        ])->assertOk();
    }

    private function userWithRole(string $slug): User
    {
        $user = User::factory()->create();
        $role = Role::query()->where('slug', $slug)->firstOrFail();
        $user->roles()->attach($role->id);

        return $user;
    }
}
