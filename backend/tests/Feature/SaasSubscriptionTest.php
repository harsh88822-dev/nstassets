<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Contract;
use App\Models\Customer;
use App\Models\EndCustomer;
use App\Models\IdentifierSequence;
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

class SaasSubscriptionTest extends TestCase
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

    public function test_admin_can_manage_a_saas_subscription(): void
    {
        $admin = $this->userWithRole('admin');
        $this->signIn($admin);

        $product = $this->productType();
        $project = Project::query()->create(['name' => 'Cloud site', 'code' => 'CLD', 'status' => 'active']);
        $location = Location::query()->create(['type' => 'site', 'name' => 'Head office', 'status' => 'active']);
        $customer = Customer::query()->create(['name' => 'Acme', 'code' => 'ACME', 'status' => 'active']);
        $endCustomer = EndCustomer::query()->create(['name' => 'Acme Site', 'code' => 'ACME-SITE', 'status' => 'active']);
        Contract::query()->create(['contract_number' => 'CNT-SAAS-1', 'customer_id' => $customer->id, 'status' => 'active']);
        $year = now()->year;

        $created = $this->postJson('/api/v1/saas', [
            'product_type_id' => $product->id,
            'project_id' => $project->id,
            'category_id' => $product->category_id,
            'location_id' => $location->id,
            'customer_id' => $endCustomer->id,
            'contract_number' => 'CNT-SAAS-1',
            'license_start_date' => '2026-01-15',
            'license_end_date' => '2027-01-14',
            'purchase_date' => '2026-01-10',
            'installation_date' => '2026-01-16',
        ])->assertCreated()->json('data');

        $this->assertSame("SUB-{$year}-000001", $created['subscription_id']);
        $this->assertSame('Access Point', $created['product']['name']);
        $this->assertSame('CNT-SAAS-1', $created['contract_number']);
        $this->assertSame('2026-01-15', $created['license_start_date']);

        $this->getJson('/api/v1/saas?search=SUB-'.$year)
            ->assertOk()
            ->assertJsonPath('data.0.id', $created['id'])
            ->assertJsonStructure(['data', 'meta' => ['current_page', 'last_page', 'total']]);

        $this->putJson('/api/v1/saas/'.$created['id'], [
            'product_type_id' => $product->id,
            'project_id' => $project->id,
            'category_id' => $product->category_id,
            'location_id' => $location->id,
            'customer_id' => $endCustomer->id,
            'contract_number' => 'CNT-SAAS-1',
            'license_start_date' => '2026-02-01',
            'license_end_date' => '2027-01-31',
            'purchase_date' => '2026-01-10',
            'installation_date' => '2026-02-02',
        ])->assertOk()->assertJsonPath('data.license_start_date', '2026-02-01');

        $this->deleteJson('/api/v1/saas/'.$created['id'])->assertOk();
        $this->getJson('/api/v1/saas/'.$created['id'])->assertNotFound();

        $next = $this->postJson('/api/v1/saas', [
            'product_type_id' => $product->id,
            'project_id' => $project->id,
            'category_id' => $product->category_id,
            'location_id' => $location->id,
        ])->assertCreated()->json('data.subscription_id');

        $this->assertSame("SUB-{$year}-000002", $next);
        $this->assertSame(3, IdentifierSequence::query()->where('sequence_key', 'saas-'.$year)->value('next_number'));
    }

    public function test_saas_rejects_mismatched_product_and_bad_dates(): void
    {
        $admin = $this->userWithRole('admin');
        $this->signIn($admin);

        $product = $this->productType();
        $otherCategory = Category::query()->create(['name' => 'Other '.uniqid(), 'status' => 'active']);
        $project = Project::query()->create(['name' => 'Site S', 'code' => 'S1', 'status' => 'active']);
        $location = Location::query()->create(['type' => 'site', 'name' => 'Warehouse', 'status' => 'active']);

        $this->postJson('/api/v1/saas', [
            'product_type_id' => $product->id,
            'project_id' => $project->id,
            'category_id' => $otherCategory->id,
            'location_id' => $location->id,
        ])->assertUnprocessable()->assertJsonValidationErrors(['product_type_id']);

        $this->postJson('/api/v1/saas', [
            'product_type_id' => $product->id,
            'project_id' => $project->id,
            'category_id' => $product->category_id,
            'location_id' => $location->id,
            'license_start_date' => '2026-06-01',
            'license_end_date' => '2026-05-01',
        ])->assertUnprocessable()->assertJsonValidationErrors(['license_end_date']);

        $this->postJson('/api/v1/saas', [
            'product_type_id' => $product->id,
            'project_id' => $project->id,
            'category_id' => $product->category_id,
            'location_id' => $location->id,
            'contract_number' => 'CNT-NEW',
        ])->assertUnprocessable()->assertJsonValidationErrors(['contract_number']);
    }

    public function test_viewer_can_list_saas_but_cannot_create(): void
    {
        $viewer = $this->userWithRole('viewer');
        $this->signIn($viewer);

        $this->getJson('/api/v1/saas')->assertOk()->assertJsonCount(0, 'data');
        $this->postJson('/api/v1/saas', [])->assertForbidden();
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
