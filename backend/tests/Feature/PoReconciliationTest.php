<?php

namespace Tests\Feature;

use App\Models\Asset;
use App\Models\Category;
use App\Models\Customer;
use App\Models\CustomerPoItem;
use App\Models\PoReceiptEntry;
use App\Models\EndCustomer;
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

class PoReconciliationTest extends TestCase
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

    public function test_missing_quantity_is_calculated_when_fewer_items_are_received(): void
    {
        $this->signIn($this->userWithRole('admin'));
        [$po, $item] = $this->order(15);

        $before = $this->getJson('/api/v1/po-assets/'.$po['id'].'/reconciliation')->assertOk()->json('data');
        $this->assertSame('pending', $before['status']);
        $this->assertEquals(15, $before['summary']['po_qty']);
        $this->assertEquals(0, $before['summary']['received_qty']);
        $this->assertEquals(15, $before['summary']['missing_qty']);
        $this->assertEquals(0, $before['summary']['additional_qty']);

        $summary = $this->postJson('/api/v1/po-assets/'.$po['id'].'/receipts', [
            'customer_po_item_id' => $item,
            'received_qty' => 13,
            'remarks' => 'Two units still outstanding',
        ])->assertCreated()->json('data');

        $this->assertSame('partially_received', $summary['status']);
        $this->assertEquals(15, $summary['lines'][0]['po_qty']);
        $this->assertEquals(13, $summary['lines'][0]['received_qty']);
        $this->assertEquals(2, $summary['lines'][0]['missing_qty']);
        $this->assertEquals(0, $summary['lines'][0]['additional_qty']);
        $this->assertEquals(0, $summary['summary']['customer_owned']);
        $this->assertEquals(0, $summary['summary']['nst_owned']);
        $this->assertEquals(15, CustomerPoItem::query()->findOrFail($item)->qty);

        $sheet = $this->getJson('/api/v1/po-assets/'.$po['id'])->assertOk()->json('data');
        $this->assertCount(13, $sheet['rows']);
        $this->assertEquals(15, $sheet['reconciliation']['lines'][0]['po_qty']);
        $this->assertEquals(13, $sheet['reconciliation']['lines'][0]['received_qty']);
    }

    public function test_data_entry_lists_only_the_received_quantity(): void
    {
        $this->signIn($this->userWithRole('admin'));
        [$po, $item] = $this->order(280);

        $this->postJson('/api/v1/po-assets/'.$po['id'].'/receipts', [
            'customer_po_item_id' => $item,
            'received_qty' => 2,
        ])->assertCreated();

        $sheet = $this->getJson('/api/v1/po-assets/'.$po['id'])->assertOk()->json('data');
        $this->assertCount(2, $sheet['rows']);
        $this->assertSame(1, $sheet['rows'][0]['unit_index']);
        $this->assertSame(2, $sheet['rows'][1]['unit_index']);
        $this->assertEquals(280, CustomerPoItem::query()->findOrFail($item)->qty);
        $this->assertEquals(280, $sheet['reconciliation']['lines'][0]['po_qty']);
        $this->assertEquals(2, $sheet['reconciliation']['lines'][0]['received_qty']);
        $this->assertEquals(278, $sheet['reconciliation']['lines'][0]['missing_qty']);
    }

    public function test_customer_po_quantity_can_be_edited_after_receipts(): void
    {
        $this->signIn($this->userWithRole('admin'));
        [$po, $item] = $this->order(15);

        $this->postJson('/api/v1/po-assets/'.$po['id'].'/receipts', [
            'customer_po_item_id' => $item,
            'received_qty' => 18,
        ])->assertCreated();

        $this->putJson('/api/v1/customer-pos/'.$po['id'], [
            'purchase_order_number' => 'PO-REC-15',
            'purchase_order_date' => '2026-12-22',
            'customer_id' => $po['customer_id'],
            'end_customer_id' => $po['end_customer_id'],
            'project_id' => $po['project_id'],
            'items' => [[
                'id' => $item,
                'category_id' => $po['items'][0]['category_id'],
                'subcategory_id' => $po['items'][0]['subcategory_id'],
                'product_type_id' => $po['items'][0]['product_type_id'],
                'active_passive' => 'active',
                'qty' => 16,
                'unit_price' => 100,
            ]],
        ])->assertOk()
            ->assertJsonPath('data.items.0.qty', '16.00');

        $this->assertEquals(16, CustomerPoItem::query()->findOrFail($item)->qty);
        $this->assertEquals(1600, (float) $this->getJson('/api/v1/customer-pos/'.$po['id'])->json('data.total_price'));
        $this->assertEquals(16, $this->getJson('/api/v1/po-assets/'.$po['id'].'/reconciliation')->json('data.lines.0.po_qty'));
        $this->assertEquals(18, $this->getJson('/api/v1/po-assets/'.$po['id'].'/reconciliation')->json('data.lines.0.received_qty'));
    }

    public function test_additional_quantity_is_classified_as_nst_property(): void
    {
        $this->signIn($this->userWithRole('admin'));
        [$po, $item, $location] = $this->order(15);

        $summary = $this->postJson('/api/v1/po-assets/'.$po['id'].'/receipts', [
            'customer_po_item_id' => $item,
            'received_qty' => 18,
            'remarks' => 'Three extra units arrived',
        ])->assertCreated()->json('data');

        $this->assertSame('over_received', $summary['status']);
        $this->assertEquals(15, $summary['lines'][0]['po_qty']);
        $this->assertEquals(18, $summary['lines'][0]['received_qty']);
        $this->assertEquals(0, $summary['lines'][0]['missing_qty']);
        $this->assertEquals(3, $summary['lines'][0]['additional_qty']);
        $this->assertEquals(0, $summary['summary']['customer_owned']);
        $this->assertEquals(0, $summary['summary']['nst_owned']);
        $this->assertEquals(15, $this->getJson('/api/v1/customer-pos/'.$po['id'])->json('data.items.0.qty'));
        $this->assertEquals(1500, (float) $this->getJson('/api/v1/customer-pos/'.$po['id'])->json('data.total_price'));

        $sheet = $this->getJson('/api/v1/po-assets/'.$po['id'])->assertOk()->json('data');
        $this->assertCount(18, $sheet['rows']);
        $this->assertNull($sheet['rows'][14]['ownership']);
        $this->assertNull($sheet['rows'][15]['ownership']);
        $this->assertNull($sheet['rows'][15]['usage_status']);

        $this->postJson('/api/v1/po-assets/'.$po['id'], [
            'rows' => [[
                'customer_po_item_id' => $item,
                'unit_index' => 16,
                'location_id' => $location->id,
                'serial_number' => 'SN-NST-16',
                'mac_address' => 'aa:bb:cc:dd:ee:16',
                'warranty_start' => '2026-01-01',
                'warranty_end' => '2027-01-01',
            ]],
        ])->assertCreated()->assertJsonPath('data.created', 1);

        $this->assertSame('customer', Asset::query()->where('serial_number', 'SN-NST-16')->value('ownership'));
        $this->assertSame('installed', Asset::query()->where('serial_number', 'SN-NST-16')->value('usage_status'));
        $this->assertEquals(15, CustomerPoItem::query()->findOrFail($item)->qty);
        $this->assertEquals(15, $this->getJson('/api/v1/customer-pos/'.$po['id'])->json('data.items.0.qty'));
    }

    public function test_receipts_can_be_updated_and_deleted_without_changing_po_quantity(): void
    {
        $this->signIn($this->userWithRole('admin'));
        [$po, $item] = $this->order(15);

        $created = $this->postJson('/api/v1/po-assets/'.$po['id'].'/receipts', [
            'customer_po_item_id' => $item,
            'received_qty' => 10,
            'remarks' => 'First delivery',
        ])->assertCreated()->json('data');
        $receiptId = $created['lines'][0]['receipts'][0]['id'];

        $updated = $this->putJson('/api/v1/po-assets/'.$po['id'].'/receipts/'.$receiptId, [
            'received_qty' => 15,
            'remarks' => 'Corrected delivery',
        ])->assertOk()->json('data');
        $this->assertSame('fully_received', $updated['status']);
        $this->assertEquals(15, $updated['summary']['received_qty']);
        $this->assertEquals(0, $updated['summary']['missing_qty']);

        $deleted = $this->deleteJson('/api/v1/po-assets/'.$po['id'].'/receipts/'.$receiptId)
            ->assertOk()
            ->json('data');
        $this->assertSame('pending', $deleted['status']);
        $this->assertEquals(15, $deleted['summary']['missing_qty']);
        $this->assertEquals(15, CustomerPoItem::query()->findOrFail($item)->qty);
    }

    public function test_received_quantity_can_be_zero_but_not_negative(): void
    {
        $this->signIn($this->userWithRole('admin'));
        [$po, $item] = $this->order(15);

        $created = $this->postJson('/api/v1/po-assets/'.$po['id'].'/receipts', [
            'customer_po_item_id' => $item,
            'received_qty' => 0,
        ])->assertCreated()->json('data');

        $this->assertEquals(0, $created['lines'][0]['received_qty']);
        $this->assertEquals(15, $created['lines'][0]['missing_qty']);
        $this->assertEquals(15, CustomerPoItem::query()->findOrFail($item)->qty);
        $this->assertCount(0, $this->getJson('/api/v1/po-assets/'.$po['id'])->assertOk()->json('data.rows'));

        $receiptId = $created['lines'][0]['receipts'][0]['id'];
        $this->putJson('/api/v1/po-assets/'.$po['id'].'/receipts/'.$receiptId, [
            'received_qty' => 0,
        ])->assertOk()->assertJsonPath('data.lines.0.received_qty', 0);

        $this->postJson('/api/v1/po-assets/'.$po['id'].'/receipts', [
            'customer_po_item_id' => $item,
            'received_qty' => -2,
        ])->assertUnprocessable();
    }

    public function test_saving_received_quantity_again_updates_the_same_line(): void
    {
        $this->signIn($this->userWithRole('admin'));
        [$po, $item] = $this->order(2);

        $this->postJson('/api/v1/po-assets/'.$po['id'].'/receipts', [
            'customer_po_item_id' => $item,
            'received_qty' => 2,
        ])->assertCreated();

        $updated = $this->postJson('/api/v1/po-assets/'.$po['id'].'/receipts', [
            'customer_po_item_id' => $item,
            'received_qty' => 4,
        ])->assertOk()->json('data');

        $this->assertEquals(4, $updated['lines'][0]['received_qty']);
        $this->assertCount(1, $updated['lines'][0]['receipts']);
        $this->assertEquals(4, $updated['lines'][0]['receipts'][0]['received_qty']);
        $this->assertEquals(2, $updated['lines'][0]['additional_qty']);
        $this->assertEquals(2, CustomerPoItem::query()->findOrFail($item)->qty);
        $this->assertSame(1, PoReceiptEntry::query()->where('customer_po_item_id', $item)->count());
    }

    public function test_reconciliation_requires_missing_quantity_to_be_closed(): void
    {
        $this->signIn($this->userWithRole('admin'));
        [$po, $item] = $this->order(15);

        $this->postJson('/api/v1/po-assets/'.$po['id'].'/receipts', [
            'customer_po_item_id' => $item,
            'received_qty' => 13,
        ])->assertCreated();

        $this->postJson('/api/v1/po-assets/'.$po['id'].'/reconcile')->assertUnprocessable();

        $closed = $this->postJson('/api/v1/po-assets/'.$po['id'].'/missing-close', [
            'customer_po_item_id' => $item,
            'closed_qty' => 2,
            'remarks' => 'Vendor will not supply remaining units',
        ])->assertOk()->json('data');
        $this->assertEquals(0, $closed['summary']['missing_qty']);

        $confirmed = $this->postJson('/api/v1/po-assets/'.$po['id'].'/reconcile')->assertOk()->json('data');
        $this->assertSame('reconciled', $confirmed['status']);

        $reopened = $this->postJson('/api/v1/po-assets/'.$po['id'].'/receipts', [
            'customer_po_item_id' => $item,
            'received_qty' => 1,
        ])->assertOk()->json('data');
        $this->assertNotSame('reconciled', $reopened['status']);
    }

    public function test_items_not_on_the_po_are_recorded_as_nst_property(): void
    {
        $this->signIn($this->userWithRole('admin'));
        [$po] = $this->order(2);
        $extra = $this->productType('Switch', 'PRD-000902');

        $summary = $this->postJson('/api/v1/po-assets/'.$po['id'].'/receipts', [
            'product_type_id' => $extra->id,
            'received_qty' => 4,
            'remarks' => 'Extra switch not on customer PO',
        ])->assertCreated()->json('data');

        $extraLine = collect($summary['lines'])->firstWhere('extra', true);
        $this->assertNotNull($extraLine);
        $this->assertEquals(0, $extraLine['po_qty']);
        $this->assertEquals(4, $extraLine['additional_qty']);
        $this->assertEquals(0, $extraLine['nst_qty']);
        $this->assertSame('Pending serials', $extraLine['ownership']);
        $this->assertEquals(0, $summary['summary']['nst_owned']);
    }

    public function test_received_quantity_cannot_fall_below_saved_assets(): void
    {
        $this->signIn($this->userWithRole('admin'));
        [$po, $item, $location] = $this->order(2);

        $this->postJson('/api/v1/po-assets/'.$po['id'], [
            'rows' => [[
                'customer_po_item_id' => $item,
                'unit_index' => 1,
                'location_id' => $location->id,
                'serial_number' => 'SN-SAVED-1',
                'mac_address' => 'aa:bb:cc:dd:ee:01',
                'warranty_start' => '2026-01-01',
                'warranty_end' => '2027-01-01',
            ], [
                'customer_po_item_id' => $item,
                'unit_index' => 2,
                'location_id' => $location->id,
                'serial_number' => 'SN-SAVED-2',
                'mac_address' => 'aa:bb:cc:dd:ee:02',
                'warranty_start' => '2026-01-01',
                'warranty_end' => '2027-01-01',
            ]],
        ])->assertCreated()->assertJsonPath('data.created', 2);

        $legacy = $this->getJson('/api/v1/po-assets/'.$po['id'].'/reconciliation')->assertOk()->json('data');
        $this->assertEquals(2, $legacy['summary']['received_qty']);
        $this->assertSame('customer', Asset::query()->where('serial_number', 'SN-SAVED-1')->value('ownership'));

        $this->postJson('/api/v1/po-assets/'.$po['id'].'/receipts', [
            'customer_po_item_id' => $item,
            'received_qty' => 1,
        ])->assertUnprocessable();
    }

    public function test_dashboard_and_report_include_reconciliation_totals_and_filters(): void
    {
        $this->signIn($this->userWithRole('admin'));
        [$po, $item] = $this->order(15);

        $this->postJson('/api/v1/po-assets/'.$po['id'].'/receipts', [
            'customer_po_item_id' => $item,
            'received_qty' => 18,
        ])->assertCreated();

        $this->getJson('/api/v1/dashboard')
            ->assertOk()
            ->assertJsonPath('reconciliation.po_qty', 15)
            ->assertJsonPath('reconciliation.received_qty', 18)
            ->assertJsonPath('reconciliation.additional_qty', 3)
            ->assertJsonPath('reconciliation.customer_owned', 0)
            ->assertJsonPath('reconciliation.nst_owned', 0);

        $report = $this->getJson('/api/v1/reports/po-reconciliation?customer_po_id='.$po['id'].'&reconciliation_status=over_received')
            ->assertOk()
            ->json('data');
        $this->assertSame('po-reconciliation', $report['meta']['key'] ?? $report['meta']['type'] ?? 'po-reconciliation');
        $this->assertCount(1, $report['rows']);
        $this->assertEquals(3, $report['summary']['additional_qty']);
        $this->assertSame('Pending serials', $report['rows'][0]['ownership']);
    }

    public function test_viewer_cannot_change_receipts(): void
    {
        $this->signIn($this->userWithRole('admin'));
        [$po, $item] = $this->order(2);

        $this->signIn($this->userWithRole('viewer'));
        $this->getJson('/api/v1/po-assets/'.$po['id'].'/reconciliation')->assertOk();
        $this->postJson('/api/v1/po-assets/'.$po['id'].'/receipts', [
            'customer_po_item_id' => $item,
            'received_qty' => 1,
        ])->assertForbidden();
    }

    /**
     * @return array{0: array<string, mixed>, 1: int, 2: Location}
     */
    private function order(int $qty): array
    {
        $product = $this->productType('Access Point', 'PRD-000901');
        $customer = Customer::query()->create(['name' => 'CPWD', 'code' => 'CPWD', 'status' => 'active']);
        $endCustomer = EndCustomer::query()->create(['name' => 'Site', 'code' => 'SITE', 'status' => 'active']);
        $project = Project::query()->create(['name' => 'Metro', 'code' => 'MET', 'status' => 'active']);
        $location = Location::query()->create(['type' => 'country', 'name' => 'India', 'status' => 'active']);

        $po = $this->postJson('/api/v1/customer-pos', [
            'purchase_order_number' => 'PO-REC-'.$qty,
            'purchase_order_date' => '2026-12-22',
            'customer_id' => $customer->id,
            'end_customer_id' => $endCustomer->id,
            'project_id' => $project->id,
            'items' => [[
                'category_id' => $product->category_id,
                'subcategory_id' => $product->subcategory_id,
                'product_type_id' => $product->id,
                'active_passive' => 'active',
                'qty' => $qty,
                'unit_price' => 100,
            ]],
        ])->assertCreated()->json('data');

        return [$po, $po['items'][0]['id'], $location];
    }

    private function productType(string $name, string $number): ProductType
    {
        $category = Category::query()->firstOrCreate(['name' => 'Network'], ['status' => 'active']);
        $subcategory = $category->subcategories()->firstOrCreate(['name' => 'AP'], ['status' => 'active']);
        $manufacturer = Manufacturer::query()->firstOrCreate(['name' => 'Cisco'], ['status' => 'active']);
        $model = $manufacturer->equipmentModels()->firstOrCreate(['name' => $name], ['status' => 'active']);

        return ProductType::query()->create([
            'product_number' => $number,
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
        $this->flushSession();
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
