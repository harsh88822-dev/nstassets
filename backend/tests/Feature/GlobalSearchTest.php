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

class GlobalSearchTest extends TestCase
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

    public function test_global_search_finds_assets_and_catalog_records(): void
    {
        $this->signIn($this->userWithRole('admin'));

        $project = Project::query()->create(['name' => 'Alpha Site', 'code' => 'ALP-01', 'status' => 'active']);
        $category = Category::query()->create(['name' => 'Networking Gear', 'status' => 'active']);
        $subcategory = $category->subcategories()->create(['name' => 'Access Points', 'status' => 'active']);
        $brand = Manufacturer::query()->create(['name' => 'Cisco Systems', 'status' => 'active']);
        $model = $brand->equipmentModels()->create(['name' => 'CW9176', 'status' => 'active']);
        $product = ProductType::query()->create([
            'product_number' => 'PRD-100001',
            'name' => 'Lobby AP',
            'category_id' => $category->id,
            'subcategory_id' => $subcategory->id,
            'manufacturer_id' => $brand->id,
            'model_id' => $model->id,
            'status' => 'active',
        ]);
        $location = Location::query()->create(['type' => 'country', 'name' => 'India', 'status' => 'active']);
        $status = AssetStatus::query()->where('slug', 'in_stock')->firstOrFail();

        $this->postJson('/api/v1/assets', [
            'product_type_id' => $product->id,
            'project_id' => $project->id,
            'location_id' => $location->id,
            'asset_status_id' => $status->id,
            'active_passive' => 'passive',
            'serial_number' => 'SN-SEARCH-99',
        ])->assertCreated();

        $result = $this->getJson('/api/v1/dashboard/search?q=SEARCH')
            ->assertOk()
            ->json('data');

        $this->assertGreaterThan(0, $result['total']);
        $keys = collect($result['groups'])->pluck('key')->all();
        $this->assertContains('assets', $keys);

        $projectHit = $this->getJson('/api/v1/dashboard/search?q=Alpha')
            ->assertOk()
            ->json('data');
        $this->assertContains('projects', collect($projectHit['groups'])->pluck('key'));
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
