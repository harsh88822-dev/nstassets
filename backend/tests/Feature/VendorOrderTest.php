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

class VendorOrderTest extends TestCase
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

    public function test_quantity_report_shows_shortfall_extra_and_unordered_lines(): void
    {
        $this->signIn($this->userWithRole('admin'));
        [$po, $switch, $phone] = $this->order();

        $this->postJson('/api/v1/vendor-orders', [
            'customer_po_id' => $po['id'],
            'vendor_name' => 'Cisco partner',
            'vendor_order_number' => 'VO-90',
            'order_date' => '2026-12-20',
            'items' => [[
                'customer_po_item_id' => $switch,
                'ordered_qty' => 90,
                'received_qty' => 110,
            ]],
        ])->assertCreated()
            ->assertJsonPath('data.order_number', 'VPO-2026-000001');

        $report = $this->getJson('/api/v1/reports/po-quantity')->assertOk()->json('data');
        $rows = collect($report['rows'])->keyBy('product');

        $switchRow = $rows->first(fn (array $row) => str_contains((string) $row['product'], 'Switch'));
        $phoneRow = $rows->first(fn (array $row) => str_contains((string) $row['product'], 'Phone'));

        $this->assertSame(100.0, (float) $switchRow['customer_qty']);
        $this->assertSame(90.0, (float) $switchRow['vendor_qty']);
        $this->assertSame(110.0, (float) $switchRow['received_qty']);
        $this->assertSame(10.0, (float) $switchRow['shortfall']);
        $this->assertSame(20.0, (float) $switchRow['extra']);
        $this->assertSame('Short and extra', $switchRow['status']);

        $this->assertSame(10.0, (float) $phoneRow['customer_qty']);
        $this->assertSame(0.0, (float) $phoneRow['vendor_qty']);
        $this->assertSame(10.0, (float) $phoneRow['shortfall']);
        $this->assertSame(0.0, (float) $phoneRow['extra']);
        $this->assertSame('Not ordered', $phoneRow['status']);

        $this->assertSame(20.0, (float) $report['summary']['shortfall']);
        $this->assertSame(20.0, (float) $report['summary']['extra']);
        $this->assertSame(1, $report['summary']['not_ordered']);
    }

    public function test_multiple_vendor_orders_are_summed_and_customer_po_lines_keep_their_ids(): void
    {
        $this->signIn($this->userWithRole('admin'));
        [$po, $switch] = $this->order();

        $this->postJson('/api/v1/vendor-orders', [
            'customer_po_id' => $po['id'],
            'vendor_name' => 'Vendor A',
            'order_date' => '2026-12-20',
            'items' => [['customer_po_item_id' => $switch, 'ordered_qty' => 40, 'received_qty' => 40]],
        ])->assertCreated();

        $this->postJson('/api/v1/vendor-orders', [
            'customer_po_id' => $po['id'],
            'vendor_name' => 'Vendor B',
            'order_date' => '2026-12-21',
            'items' => [['customer_po_item_id' => $switch, 'ordered_qty' => 50, 'received_qty' => 45]],
        ])->assertCreated();

        $updated = $this->putJson('/api/v1/customer-pos/'.$po['id'], [
            'purchase_order_number' => 'PO-QTY-1',
            'purchase_order_date' => '2026-12-22',
            'customer_id' => $po['customer_id'],
            'end_customer_id' => $po['end_customer_id'],
            'project_id' => $po['project_id'],
            'items' => [
                [
                    'id' => $switch,
                    'category_id' => $po['items'][0]['category_id'],
                    'subcategory_id' => $po['items'][0]['subcategory_id'],
                    'product_type_id' => $po['items'][0]['product_type_id'],
                    'active_passive' => 'active',
                    'qty' => 100,
                    'unit_price' => 100,
                ],
                [
                    'id' => $po['items'][1]['id'],
                    'category_id' => $po['items'][1]['category_id'],
                    'subcategory_id' => $po['items'][1]['subcategory_id'],
                    'product_type_id' => $po['items'][1]['product_type_id'],
                    'active_passive' => 'passive',
                    'qty' => 10,
                    'unit_price' => 50,
                ],
            ],
        ])->assertOk()->json('data');

        $this->assertSame($switch, $updated['items'][0]['id']);

        $row = collect($this->getJson('/api/v1/reports/po-quantity')->json('data.rows'))
            ->first(fn (array $item) => str_contains((string) $item['product'], 'Switch'));

        $this->assertSame(90.0, (float) $row['vendor_qty']);
        $this->assertSame(85.0, (float) $row['received_qty']);
        $this->assertSame(10.0, (float) $row['shortfall']);
        $this->assertSame(0.0, (float) $row['extra']);
        $this->assertSame('Short', $row['status']);

        $this->deleteJson('/api/v1/customer-pos/'.$po['id'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['customer_po']);
    }

    public function test_viewer_can_read_vendor_orders_but_cannot_create(): void
    {
        $this->signIn($this->userWithRole('viewer'));

        $this->getJson('/api/v1/vendor-orders')->assertOk();
        $this->postJson('/api/v1/vendor-orders', [
            'customer_po_id' => 1,
            'vendor_name' => 'Vendor',
            'order_date' => '2026-12-20',
            'items' => [['customer_po_item_id' => 1, 'ordered_qty' => 1]],
        ])->assertForbidden();
    }

    /**
     * @return array{0: array<string, mixed>, 1: int, 2: int}
     */
    private function order(): array
    {
        $switch = $this->product('Switch', 'C9300');
        $phone = $this->product('Phone', 'CP-8851');
        $customer = Customer::query()->create(['name' => 'CPWD', 'code' => 'CPWD', 'status' => 'active']);
        $endCustomer = EndCustomer::query()->create(['name' => 'Site', 'code' => 'SITE', 'status' => 'active']);
        $project = Project::query()->create(['name' => 'Metro', 'code' => 'MET', 'status' => 'active']);

        $po = $this->postJson('/api/v1/customer-pos', [
            'purchase_order_number' => 'PO-QTY-1',
            'purchase_order_date' => '2026-12-22',
            'customer_id' => $customer->id,
            'end_customer_id' => $endCustomer->id,
            'project_id' => $project->id,
            'items' => [
                [
                    'category_id' => $switch->category_id,
                    'subcategory_id' => $switch->subcategory_id,
                    'product_type_id' => $switch->id,
                    'active_passive' => 'active',
                    'qty' => 100,
                    'unit_price' => 100,
                ],
                [
                    'category_id' => $phone->category_id,
                    'subcategory_id' => $phone->subcategory_id,
                    'product_type_id' => $phone->id,
                    'active_passive' => 'passive',
                    'qty' => 10,
                    'unit_price' => 50,
                ],
            ],
        ])->assertCreated()->json('data');

        return [$po, $po['items'][0]['id'], $po['items'][1]['id']];
    }

    private function product(string $name, string $modelName): ProductType
    {
        $category = Category::query()->create(['name' => $name, 'status' => 'active']);
        $subcategory = $category->subcategories()->create(['name' => $name, 'status' => 'active']);
        $manufacturer = Manufacturer::query()->create(['name' => 'Cisco '.$name, 'status' => 'active']);
        $model = $manufacturer->equipmentModels()->create(['name' => $modelName, 'status' => 'active']);

        return ProductType::query()->create([
            'product_number' => 'PRD-'.strtoupper(substr($name, 0, 3)),
            'name' => $name,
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
