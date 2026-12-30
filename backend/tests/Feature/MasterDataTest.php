<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\IdentifierSequence;
use App\Models\Manufacturer;
use App\Models\ProductType;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\ReferenceDataSeeder;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MasterDataTest extends TestCase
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

    public function test_viewer_can_list_projects_but_cannot_create_one(): void
    {
        $viewer = $this->userWithRole('viewer');
        $this->signIn($viewer);

        $this->getJson('/api/v1/projects')->assertOk()->assertJsonCount(0, 'data');
        $this->postJson('/api/v1/projects', [
            'name' => 'Tower',
            'code' => 'TWR',
            'status' => 'active',
        ])->assertForbidden();
    }

    public function test_category_filters_subcategories_and_blocks_delete_while_in_use(): void
    {
        $admin = $this->userWithRole('admin');
        $this->signIn($admin);

        $network = $this->postJson('/api/v1/categories', [
            'name' => 'Network',
            'description' => 'Switches and routers',
            'status' => 'active',
        ])->assertCreated()->json('data');

        $this->postJson('/api/v1/categories', [
            'name' => 'Power',
            'status' => 'active',
        ])->assertCreated();

        $switches = $this->postJson('/api/v1/subcategories', [
            'category_id' => $network['id'],
            'name' => 'Switches',
            'status' => 'active',
        ])->assertCreated()->json('data');

        $this->getJson('/api/v1/subcategories?dropdown=1&category_id='.$network['id'])
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Switches');

        $this->deleteJson('/api/v1/categories/'.$network['id'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['record']);

        $this->putJson('/api/v1/categories/'.$network['id'], [
            'name' => 'Network',
            'description' => 'Switches and routers',
            'status' => 'inactive',
        ])->assertOk()->assertJsonPath('data.status', 'inactive');

        $this->getJson('/api/v1/categories?dropdown=1')
            ->assertOk()
            ->assertJsonMissing(['name' => 'Network']);

        $this->deleteJson('/api/v1/subcategories/'.$switches['id'])->assertOk();
        $this->deleteJson('/api/v1/categories/'.$network['id'])->assertOk();
        $this->assertSoftDeleted('categories', ['id' => $network['id']]);
    }

    public function test_product_type_must_use_a_subcategory_from_the_selected_category(): void
    {
        $admin = $this->userWithRole('admin');
        $this->signIn($admin);

        $network = Category::query()->create(['name' => 'Network', 'status' => 'active']);
        $power = Category::query()->create(['name' => 'Power', 'status' => 'active']);
        $switches = $network->subcategories()->create(['name' => 'Switches', 'status' => 'active']);
        $manufacturer = Manufacturer::query()->create(['name' => 'Cisco Hierarchy', 'status' => 'active']);

        $this->postJson('/api/v1/product-types', [
            'name' => 'Wrong category product',
            'category_id' => $power->id,
            'subcategory_id' => $switches->id,
            'manufacturer_id' => $manufacturer->id,
            'model' => 'C9200',
            'status' => 'active',
        ])->assertUnprocessable()->assertJsonValidationErrors(['subcategory_id']);

        $created = $this->postJson('/api/v1/product-types', [
            'name' => 'Correct category product',
            'category_id' => $network->id,
            'subcategory_id' => $switches->id,
            'manufacturer_id' => $manufacturer->id,
            'model' => 'C9200',
            'status' => 'active',
        ])->assertCreated()->json('data');

        $this->assertSame('C9200', $created['model']['name']);
        $this->assertArrayNotHasKey('hsn_number', $created);
        $this->assertDatabaseHas('models', [
            'manufacturer_id' => $manufacturer->id,
            'name' => 'C9200',
            'status' => 'active',
        ]);

        $this->postJson('/api/v1/product-types', [
            'name' => 'Duplicate model product',
            'category_id' => $network->id,
            'subcategory_id' => $switches->id,
            'manufacturer_id' => $manufacturer->id,
            'model' => 'C9200',
            'status' => 'active',
        ])->assertUnprocessable()->assertJsonValidationErrors(['model']);
    }

    public function test_a_location_is_saved_with_state_city_address_and_alias(): void
    {
        $admin = $this->userWithRole('admin');
        $this->signIn($admin);

        $this->postJson('/api/v1/locations', [
            'name' => 'Head office',
            'status' => 'active',
        ])->assertUnprocessable()->assertJsonValidationErrors(['state', 'city', 'address']);

        $location = $this->postJson('/api/v1/locations', [
            'name' => 'Head office',
            'state' => 'Gujarat',
            'city' => 'Ahmedabad',
            'address' => 'SG Highway, Ahmedabad',
            'status' => 'active',
        ])->assertCreated()->json('data');

        $this->assertSame('Head office', $location['name']);
        $this->assertSame('Gujarat', $location['state']);
        $this->assertSame('Ahmedabad', $location['city']);

        $this->getJson('/api/v1/locations/places?kind=state')
            ->assertOk()
            ->assertJsonFragment(['id' => 'Gujarat', 'name' => 'Gujarat']);

        $this->getJson('/api/v1/locations/places?kind=city&state=Gujarat')
            ->assertOk()
            ->assertJsonFragment(['id' => 'Ahmedabad', 'name' => 'Ahmedabad']);

        $this->getJson('/api/v1/locations/places?kind=city&state=Maharashtra')
            ->assertOk()
            ->assertJsonMissing(['id' => 'Ahmedabad']);

        $this->getJson('/api/v1/locations?dropdown=1')
            ->assertOk()
            ->assertJsonPath('data.0.name', 'Head office');
    }

    public function test_contracts_are_filtered_by_customer_and_models_by_manufacturer(): void
    {
        $admin = $this->userWithRole('admin');
        $this->signIn($admin);

        $customer = $this->postJson('/api/v1/customers', [
            'name' => 'North Plant',
            'code' => 'NP',
            'status' => 'active',
        ])->assertCreated()->json('data');

        $other = $this->postJson('/api/v1/customers', [
            'name' => 'South Plant',
            'code' => 'SP',
            'status' => 'active',
        ])->assertCreated()->json('data');

        $this->postJson('/api/v1/contracts', [
            'contract_number' => 'C-100',
            'customer_id' => $customer['id'],
            'status' => 'active',
        ])->assertCreated();

        $this->postJson('/api/v1/contracts', [
            'contract_number' => 'C-200',
            'customer_id' => $other['id'],
            'status' => 'active',
        ])->assertCreated();

        $this->getJson('/api/v1/contracts?customer_id='.$customer['id'])
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.contract_number', 'C-100');

        $endCustomer = $this->postJson('/api/v1/end-customers', [
            'name' => 'North Plant Site',
            'code' => 'NP',
            'contact_person' => 'Riya',
            'email' => 'riya@example.com',
            'phone' => '9999999999',
            'billing_address' => 'Plant road',
            'billing_city' => 'Ahmedabad',
            'billing_state' => 'Gujarat',
            'shipping_address' => 'Warehouse road',
            'shipping_city' => 'Surat',
            'shipping_state' => 'Gujarat',
            'status' => 'active',
        ])->assertCreated()->json('data');

        $this->assertSame('North Plant Site', $endCustomer['name']);
        $this->assertSame('Plant road', $endCustomer['billing_address']);
        $this->assertSame('Warehouse road', $endCustomer['shipping_address']);
        $this->getJson('/api/v1/end-customers?dropdown=1')
            ->assertOk()
            ->assertJsonPath('data.0.code', 'NP');
        $this->getJson('/api/v1/customers/'.$customer['id'])
            ->assertOk()
            ->assertJsonPath('data.name', 'North Plant');

        $cisco = $this->postJson('/api/v1/manufacturers', [
            'name' => 'Cisco',
            'status' => 'active',
        ])->assertCreated()->json('data');

        $hp = $this->postJson('/api/v1/manufacturers', [
            'name' => 'HP',
            'status' => 'active',
        ])->assertCreated()->json('data');

        $this->postJson('/api/v1/models', [
            'manufacturer_id' => $cisco['id'],
            'name' => 'C9300',
            'status' => 'active',
        ])->assertCreated();

        $this->postJson('/api/v1/models', [
            'manufacturer_id' => $hp['id'],
            'name' => 'Aruba',
            'status' => 'active',
        ])->assertCreated();

        $this->getJson('/api/v1/models?dropdown=1&manufacturer_id='.$cisco['id'])
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'C9300');
    }

    public function test_customers_and_end_customers_save_billing_and_shipping_addresses(): void
    {
        $this->signIn($this->userWithRole('super-admin'));

        $payload = [
            'name' => 'Billing Party',
            'code' => 'BP',
            'billing_address' => 'Billing street',
            'billing_state' => 'Gujarat',
            'billing_city' => 'Ahmedabad',
            'shipping_address' => 'Shipping street',
            'shipping_state' => 'Maharashtra',
            'shipping_city' => 'Mumbai',
            'status' => 'active',
        ];

        $customer = $this->postJson('/api/v1/customers', $payload)->assertCreated()->json('data');
        $this->assertSame('Billing street', $customer['billing_address']);
        $this->assertSame('Mumbai', $customer['shipping_city']);
        $this->getJson('/api/v1/customers?search=Shipping%20street')
            ->assertOk()
            ->assertJsonPath('data.0.id', $customer['id']);

        $this->putJson('/api/v1/customers/'.$customer['id'], [
            ...$payload,
            'shipping_city' => 'Pune',
        ])->assertOk()->assertJsonPath('data.shipping_city', 'Pune');

        $endCustomer = $this->postJson('/api/v1/end-customers', [
            ...$payload,
            'code' => 'BPE',
        ])->assertCreated()->json('data');
        $this->assertSame('Ahmedabad', $endCustomer['billing_city']);
        $this->assertSame('Shipping street', $endCustomer['shipping_address']);

        $this->postJson('/api/v1/customers', [
            'name' => 'Missing state',
            'code' => 'MS',
            'billing_city' => 'Ahmedabad',
            'status' => 'active',
        ])->assertUnprocessable()->assertJsonValidationErrors(['billing_state']);

        $this->postJson('/api/v1/end-customers', [
            'name' => 'Missing shipping state',
            'code' => 'MSE',
            'shipping_city' => 'Surat',
            'status' => 'active',
        ])->assertUnprocessable()->assertJsonValidationErrors(['shipping_state']);
    }

    public function test_customers_and_end_customers_can_be_saved_without_a_code(): void
    {
        $this->signIn($this->userWithRole('super-admin'));

        $customer = $this->postJson('/api/v1/customers', [
            'name' => 'No Code Customer',
            'billing_address' => 'Same street',
            'billing_state' => 'Gujarat',
            'billing_city' => 'Ahmedabad',
            'shipping_address' => 'Same street',
            'shipping_state' => 'Gujarat',
            'shipping_city' => 'Ahmedabad',
            'status' => 'active',
        ])->assertCreated()->json('data');

        $this->assertNotSame('', $customer['code']);
        $this->assertSame('Same street', $customer['shipping_address']);
        $this->assertSame('Ahmedabad', $customer['shipping_city']);

        $this->putJson('/api/v1/customers/'.$customer['id'], [
            'name' => 'No Code Customer Updated',
            'billing_address' => 'Same street',
            'billing_state' => 'Gujarat',
            'billing_city' => 'Ahmedabad',
            'shipping_address' => 'Same street',
            'shipping_state' => 'Gujarat',
            'shipping_city' => 'Ahmedabad',
            'status' => 'active',
        ])->assertOk()->assertJsonPath('data.code', $customer['code']);

        $endCustomer = $this->postJson('/api/v1/end-customers', [
            'name' => 'No Code End Customer',
            'status' => 'active',
        ])->assertCreated()->json('data');

        $this->assertNotSame('', $endCustomer['code']);
        $this->assertNotSame($customer['code'], $endCustomer['code']);
    }

    public function test_distributors_require_billing_details_and_have_no_shipping_address(): void
    {
        $this->signIn($this->userWithRole('super-admin'));

        $this->postJson('/api/v1/distributors', [
            'name' => 'Incomplete Distributor',
            'status' => 'active',
        ])->assertUnprocessable()->assertJsonValidationErrors([
            'contact_person',
            'email',
            'phone',
            'billing_address',
            'billing_state',
            'billing_city',
        ]);

        $distributor = $this->postJson('/api/v1/distributors', [
            'name' => 'West Distribution',
            'contact_person' => 'Meera',
            'email' => 'meera@example.com',
            'phone' => '9888888888',
            'billing_address' => 'Ring road',
            'billing_state' => 'Gujarat',
            'billing_city' => 'Ahmedabad',
            'status' => 'active',
        ])->assertCreated()->json('data');

        $this->assertNotSame('', $distributor['code']);
        $this->assertSame('Ring road', $distributor['billing_address']);
        $this->assertArrayNotHasKey('shipping_address', $distributor);
        $this->getJson('/api/v1/distributors?search=Ring%20road')
            ->assertOk()
            ->assertJsonPath('data.0.id', $distributor['id']);
    }

    public function test_product_numbers_are_generated_once_and_never_reused(): void
    {
        $admin = $this->userWithRole('admin');
        $this->signIn($admin);

        $payload = $this->productPayload();
        $first = $this->postJson('/api/v1/product-types', $payload)->assertCreated()->json('data');
        $second = $this->postJson('/api/v1/product-types', [...$payload, 'name' => 'Core switch', 'model' => 'C9500'])->assertCreated()->json('data');

        $this->assertSame('PRD-000001', $first['product_number']);
        $this->assertSame('PRD-000002', $second['product_number']);

        $this->putJson('/api/v1/product-types/'.$first['id'], [...$payload, 'name' => 'Renamed switch'])
            ->assertOk()
            ->assertJsonPath('data.product_number', 'PRD-000001');

        $this->deleteJson('/api/v1/product-types/'.$first['id'])->assertOk();

        $third = $this->postJson('/api/v1/product-types', [...$payload, 'name' => 'Replacement'])->assertCreated()->json('data');
        $this->assertSame('PRD-000003', $third['product_number']);
        $this->assertSame(4, IdentifierSequence::query()->where('sequence_key', 'product')->value('next_number'));
        $this->assertSoftDeleted(ProductType::class, ['id' => $first['id']]);
    }

    public function test_asset_statuses_can_be_edited_and_deleted(): void
    {
        $admin = $this->userWithRole('admin');
        $this->signIn($admin);

        $builtIn = $this->getJson('/api/v1/asset-statuses')->assertOk()->json('data.0');

        $this->putJson('/api/v1/asset-statuses/'.$builtIn['id'], [
            'name' => 'Ready',
            'description' => 'Renamed built-in status',
            'sort_order' => 1,
            'is_active' => false,
        ])->assertOk()
            ->assertJsonPath('data.name', 'Ready')
            ->assertJsonPath('data.is_active', false)
            ->assertJsonPath('data.slug', $builtIn['slug']);

        $this->deleteJson('/api/v1/asset-statuses/'.$builtIn['id'])->assertOk();
        $this->assertDatabaseMissing('asset_statuses', ['id' => $builtIn['id']]);

        $custom = $this->postJson('/api/v1/asset-statuses', [
            'name' => 'In transit',
            'sort_order' => 20,
            'is_active' => true,
        ])->assertCreated()->json('data');

        $this->assertSame('in-transit', $custom['slug']);
        $this->deleteJson('/api/v1/asset-statuses/'.$custom['id'])->assertOk();
    }

    /**
     * @return array<string, mixed>
     */
    private function productPayload(): array
    {
        $category = Category::query()->create(['name' => 'Network', 'status' => 'active']);
        $subcategory = $category->subcategories()->create(['name' => 'Switches', 'status' => 'active']);
        $manufacturer = Manufacturer::query()->create(['name' => 'Cisco', 'status' => 'active']);

        return [
            'name' => 'Cisco C9300',
            'category_id' => $category->id,
            'subcategory_id' => $subcategory->id,
            'manufacturer_id' => $manufacturer->id,
            'model' => 'C9300',
            'status' => 'active',
        ];
    }

    private function signIn(User $user): void
    {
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
