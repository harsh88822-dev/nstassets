<?php

namespace Tests\Feature;

use App\Models\AssetStatus;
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
use Tests\TestCase;

class ReportsTest extends TestCase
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

    public function test_reports_catalog_requires_permission(): void
    {
        $this->signIn($this->userWithRole('technician'));

        $this->getJson('/api/v1/reports')->assertForbidden();
    }

    public function test_inventory_and_project_reports_return_counts(): void
    {
        $this->signIn($this->userWithRole('admin'));
        $project = $this->project();
        $this->createAsset($project, now()->addDays(10)->toDateString());
        $this->createAsset($project, now()->subDays(5)->toDateString());

        $this->getJson('/api/v1/reports')
            ->assertOk()
            ->assertJsonFragment(['key' => 'by-project'])
            ->assertJsonFragment(['key' => 'warranty']);

        $inventory = $this->getJson('/api/v1/reports/inventory')->assertOk()->json('data');
        $this->assertSame(2, $inventory['summary']['total']);
        $this->assertSame(1, $inventory['summary']['expired_warranty']);
        $this->assertSame(1, $inventory['summary']['expiring_90']);
        $this->assertCount(2, $inventory['rows']);
        $this->assertArrayHasKey('asset_code', $inventory['rows'][0]);
        $this->assertArrayHasKey('serial_number', $inventory['rows'][0]);
        $this->assertArrayHasKey('mac_address', $inventory['rows'][0]);

        $byProject = $this->getJson('/api/v1/reports/by-project')->assertOk()->json('data');
        $this->assertSame(2, $byProject['summary']['total_units']);
        $this->assertCount(1, $byProject['rows']);
        $this->assertSame($project->name, $byProject['rows'][0]['label']);
        $this->assertSame(2, $byProject['rows'][0]['units']);

        $byProjectUnits = $this->getJson('/api/v1/reports/by-project?view=units')->assertOk()->json('data');
        $this->assertCount(2, $byProjectUnits['rows']);
        $this->assertArrayHasKey('serial_number', $byProjectUnits['rows'][0]);
        $this->assertArrayHasKey('mac_address', $byProjectUnits['rows'][0]);

        $stock = $this->getJson('/api/v1/reports/product-stock')->assertOk()->json('data');
        $this->assertSame(2, $stock['summary']['total']);
        $this->assertCount(2, $stock['rows']);
        $this->assertArrayHasKey('serial_number', $stock['rows'][0]);
        $this->assertArrayHasKey('asset_code', $stock['rows'][0]);
        $this->assertArrayHasKey('category', $stock['rows'][0]);
        $this->assertArrayHasKey('model', $stock['rows'][0]);
        $this->assertArrayHasKey('product', $stock['rows'][0]);
        $this->assertArrayHasKey('mac_address', $stock['rows'][0]);

        $stockSummary = $this->getJson('/api/v1/reports/product-stock?view=summary')->assertOk()->json('data');
        $this->assertSame(2, $stockSummary['summary']['total_units']);
        $this->assertSame(2, $stockSummary['summary']['product_lines']);
        $this->assertSame(1, $stockSummary['rows'][0]['units']);

        $warranty = $this->getJson('/api/v1/reports/warranty?warranty=expired')->assertOk()->json('data');
        $this->assertCount(1, $warranty['rows']);
        $this->assertSame('expired', $warranty['rows'][0]['warranty_status']);
        $this->assertArrayHasKey('days_remaining', $warranty['rows'][0]);
        $this->assertArrayHasKey('hostname', $warranty['rows'][0]);

        $attention = $this->getJson('/api/v1/reports/warranty?warranty=attention')->assertOk()->json('data');
        $this->assertCount(2, $attention['rows']);
    }

    public function test_csv_export_requires_export_permission(): void
    {
        $this->signIn($this->userWithRole('viewer'));
        $this->get('/api/v1/reports/by-brand/export')->assertForbidden();
    }

    public function test_manager_can_export_csv(): void
    {
        $this->signIn($this->userWithRole('manager'));
        $this->get('/api/v1/reports/by-brand/export')
            ->assertOk()
            ->assertHeader('content-disposition');
    }

    private function createAsset(Project $project, ?string $warrantyEnd): void
    {
        $product = $this->productType();
        $location = Location::query()->create(['type' => 'country', 'name' => 'India '.uniqid(), 'status' => 'active']);
        $status = AssetStatus::query()->where('slug', 'in_stock')->firstOrFail();

        $this->postJson('/api/v1/assets', [
            'product_type_id' => $product->id,
            'location_id' => $location->id,
            'project_id' => $project->id,
            'asset_status_id' => $status->id,
            'active_passive' => 'passive',
            'serial_number' => 'SN-'.uniqid(),
            'warranty_end' => $warrantyEnd,
        ])->assertCreated();
    }

    private function project(): Project
    {
        return Project::query()->create(['name' => 'Site '.uniqid(), 'code' => 'S'.random_int(100, 999), 'status' => 'active']);
    }

    private function productType(): ProductType
    {
        $category = Category::query()->create(['name' => 'Power '.uniqid(), 'status' => 'active']);
        $subcategory = $category->subcategories()->create(['name' => 'UPS', 'status' => 'active']);
        $manufacturer = Manufacturer::query()->create(['name' => 'Cisco '.uniqid(), 'status' => 'active']);
        $model = $manufacturer->equipmentModels()->create(['name' => 'C9300', 'status' => 'active']);

        return ProductType::query()->create([
            'product_number' => 'PRD-'.str_pad((string) random_int(1, 999999), 6, '0', STR_PAD_LEFT),
            'name' => 'Cisco C9300',
            'category_id' => $category->id,
            'subcategory_id' => $subcategory->id,
            'manufacturer_id' => $manufacturer->id,
            'model_id' => $model->id,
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
