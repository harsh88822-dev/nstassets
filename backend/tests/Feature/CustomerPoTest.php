<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Customer;
use App\Models\EndCustomer;
use App\Models\Manufacturer;
use App\Models\ProductType;
use App\Models\Project;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\ReferenceDataSeeder;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CustomerPoTest extends TestCase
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

    public function test_admin_can_create_a_customer_po_with_calculated_prices(): void
    {
        $this->signIn($this->userWithRole('admin'));
        $product = $this->productType();
        $customer = Customer::query()->create([
            'name' => 'CPWD',
            'code' => 'CPWD',
            'contact_person' => 'Riya',
            'email' => 'riya@example.com',
            'phone' => '9999999999',
            'status' => 'active',
        ]);
        $endCustomer = EndCustomer::query()->create([
            'name' => 'Site Office',
            'code' => 'SITE',
            'contact_person' => 'Amit',
            'email' => 'amit@example.com',
            'phone' => '8888888888',
            'status' => 'active',
        ]);
        $project = Project::query()->create(['name' => 'Metro', 'code' => 'MET', 'status' => 'active']);
        $year = now()->year;

        $created = $this->postJson('/api/v1/customer-pos', [
            'purchase_order_number' => 'PO-1001',
            'purchase_order_date' => '2026-12-22',
            'tender_no' => 'TND-88',
            'tender_description' => 'Supply of access points',
            'customer_id' => $customer->id,
            'end_customer_id' => $endCustomer->id,
            'project_id' => $project->id,
            'items' => [[
                'product_type_id' => $product->id,
                'active_passive' => 'active',
                'description' => 'Access point supply',
                'qty' => 2,
                'unit_price' => 1000,
            ]],
        ])->assertCreated()->json('data');

        $this->assertSame("CPO-{$year}-000001", $created['po_number']);
        $this->assertSame('PO-1001', $created['purchase_order_number']);
        $this->assertSame('2026-12-22', $created['purchase_order_date']);
        $this->assertSame('TND-88', $created['tender_no']);
        $this->assertSame('Supply of access points', $created['tender_description']);
        $this->assertSame('Riya', $created['customer_contact_person']);
        $this->assertSame('Amit', $created['end_customer_contact_person']);
        $this->assertEquals(2000, (float) $created['total_price']);
        $this->assertEquals(2000, (float) $created['items'][0]['total_price']);
        $this->assertArrayNotHasKey('gst_percent', $created);
        $this->assertArrayNotHasKey('price_with_gst', $created);
        $this->assertArrayNotHasKey('price_with_gst', $created['items'][0]);
        $this->assertSame('active', $created['items'][0]['active_passive']);
        $this->assertSame('Access Point', $created['items'][0]['product_type']);
        $this->assertSame($product->category_id, $created['items'][0]['category_id']);
        $this->assertSame($product->subcategory_id, $created['items'][0]['subcategory_id']);
        $this->assertStringContainsString('CW9176', (string) $created['items'][0]['product']['name']);

        $this->getJson('/api/v1/customer-pos?search=PO-1001')
            ->assertOk()
            ->assertJsonPath('data.0.id', $created['id']);

        $this->getJson('/api/v1/customer-pos?search=TND-88')
            ->assertOk()
            ->assertJsonPath('data.0.id', $created['id']);

        $this->getJson('/api/v1/customer-pos?search=access%20points')
            ->assertOk()
            ->assertJsonPath('data.0.id', $created['id']);

        $this->putJson('/api/v1/customer-pos/'.$created['id'], [
            'purchase_order_number' => 'PO-1001',
            'purchase_order_date' => '2026-12-23',
            'tender_no' => 'TND-89',
            'tender_description' => 'Updated tender note',
            'customer_id' => $customer->id,
            'customer_contact_person' => 'Riya Shah',
            'end_customer_id' => $endCustomer->id,
            'project_id' => $project->id,
            'items' => [[
                'category_id' => $product->category_id,
                'subcategory_id' => $product->subcategory_id,
                'product_type_id' => $product->id,
                'active_passive' => 'passive',
                'description' => 'Access point supply',
                'qty' => 3,
                'unit_price' => 1000,
            ]],
        ])->assertOk()
            ->assertJsonPath('data.customer_contact_person', 'Riya Shah')
            ->assertJsonPath('data.purchase_order_date', '2026-12-23')
            ->assertJsonPath('data.tender_no', 'TND-89')
            ->assertJsonPath('data.tender_description', 'Updated tender note')
            ->assertJsonPath('data.items.0.active_passive', 'passive');

        $this->assertEquals(3000, (float) $this->getJson('/api/v1/customer-pos/'.$created['id'])->json('data.total_price'));

        $this->postJson('/api/v1/customer-pos', [
            'purchase_order_number' => 'PO-1002',
            'purchase_order_date' => '2026-12-22',
            'customer_id' => $customer->id,
            'end_customer_id' => $endCustomer->id,
            'project_id' => $project->id,
            'items' => [[
                'category_id' => $product->category_id,
                'subcategory_id' => $product->subcategory_id,
                'product_type_id' => $product->id,
                'qty' => 1,
                'unit_price' => 10,
            ]],
        ])->assertUnprocessable()->assertJsonValidationErrors(['items.0.active_passive']);

        $this->deleteJson('/api/v1/customer-pos/'.$created['id'])->assertOk();
        $this->getJson('/api/v1/customer-pos/'.$created['id'])->assertNotFound();
    }

    public function test_customer_po_saves_category_and_subcategory_from_the_part_code(): void
    {
        $this->signIn($this->userWithRole('admin'));
        $product = $this->productType();
        $other = $this->productType();
        $customer = Customer::query()->create(['name' => 'Acme', 'code' => 'ACME', 'status' => 'active']);
        $endCustomer = EndCustomer::query()->create(['name' => 'Plant', 'code' => 'PLANT', 'status' => 'active']);
        $project = Project::query()->create(['name' => 'Site P', 'code' => 'SP', 'status' => 'active']);

        $created = $this->postJson('/api/v1/customer-pos', [
            'purchase_order_number' => 'PO-2002',
            'purchase_order_date' => '2026-12-22',
            'customer_id' => $customer->id,
            'end_customer_id' => $endCustomer->id,
            'project_id' => $project->id,
            'items' => [[
                'category_id' => $product->category_id,
                'subcategory_id' => $product->subcategory_id,
                'product_type_id' => $other->id,
                'active_passive' => 'active',
                'qty' => 1,
                'unit_price' => 10,
            ]],
        ])->assertCreated()->json('data');

        $this->assertSame($other->id, $created['items'][0]['product_type_id']);
        $this->assertSame($other->category_id, $created['items'][0]['category_id']);
        $this->assertSame($other->subcategory_id, $created['items'][0]['subcategory_id']);
    }

    public function test_viewer_can_list_customer_pos_but_cannot_create(): void
    {
        $this->signIn($this->userWithRole('viewer'));

        $this->getJson('/api/v1/customer-pos')->assertOk()->assertJsonCount(0, 'data');
        $this->postJson('/api/v1/customer-pos', [])->assertForbidden();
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
