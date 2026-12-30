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

class RmaTest extends TestCase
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

    public function test_rma_replaces_serial_and_marks_inventory(): void
    {
        $admin = $this->userWithRole('admin');
        $this->signIn($admin);

        $product = $this->productType();
        $project = Project::query()->create(['name' => 'Site R', 'code' => 'R1', 'status' => 'active']);
        $location = Location::query()->create(['type' => 'country', 'name' => 'India', 'status' => 'active']);
        $status = AssetStatus::query()->where('slug', 'in_stock')->firstOrFail();

        $asset = $this->postJson('/api/v1/assets', [
            'product_type_id' => $product->id,
            'project_id' => $project->id,
            'location_id' => $location->id,
            'asset_status_id' => $status->id,
            'active_passive' => 'passive',
            'serial_number' => 'SN-OLD-1',
        ])->assertCreated()->json('data.0');

        $serials = $this->getJson('/api/v1/rmas/serials?'.http_build_query([
            'project_id' => $project->id,
            'category_id' => $product->category_id,
            'subcategory_id' => $product->subcategory_id,
        ]))->assertOk()->json('data');

        $this->assertTrue(collect($serials)->contains(fn ($row) => $row['serial_number'] === 'SN-OLD-1'));

        $this->getJson('/api/v1/rmas?per_page=15')
            ->assertOk()
            ->assertJsonStructure(['data', 'meta' => ['current_page', 'last_page', 'total']]);

        $rma = $this->postJson('/api/v1/rmas', [
            'asset_id' => $asset['id'],
            'new_serial_number' => 'SN-NEW-1',
            'rma_date' => '2026-03-15',
            'reason' => 'Hardware replacement',
        ])->assertCreated()->json('data');

        $this->assertSame('SN-OLD-1', $rma['old_serial_number']);
        $this->assertSame('SN-NEW-1', $rma['new_serial_number']);
        $this->assertSame('2026-03-15', $rma['rma_date']);

        $this->getJson('/api/v1/assets/'.$asset['id'])
            ->assertOk()
            ->assertJsonPath('data.serial_number', 'SN-NEW-1')
            ->assertJsonPath('data.original_serial_number', 'SN-OLD-1')
            ->assertJsonPath('data.rma_replaced', true)
            ->assertJsonPath('data.rma_count', 1)
            ->assertJsonPath('data.rma_date', '2026-03-15');

        $this->getJson('/api/v1/rmas')->assertOk()->assertJsonPath('data.0.new_serial_number', 'SN-NEW-1');
        $this->get('/api/v1/rmas/export')->assertOk()->assertHeader('content-disposition');
    }

    private function productType(): ProductType
    {
        $category = Category::query()->create(['name' => 'Network '.uniqid(), 'status' => 'active']);
        $subcategory = $category->subcategories()->create(['name' => 'AP', 'status' => 'active']);
        $manufacturer = Manufacturer::query()->create(['name' => 'Cisco '.uniqid(), 'status' => 'active']);
        $model = $manufacturer->equipmentModels()->create(['name' => 'CW9176', 'status' => 'active']);

        return ProductType::query()->create([
            'product_number' => 'PRD-'.str_pad((string) random_int(1, 999999), 6, '0', STR_PAD_LEFT),
            'name' => 'Access Point',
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
