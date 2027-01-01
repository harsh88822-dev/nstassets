<?php

namespace Tests\Feature;

use App\Models\Asset;
use App\Models\Category;
use App\Models\Customer;
use App\Models\EndCustomer;
use App\Models\Location;
use App\Models\Manufacturer;
use App\Models\ProductType;
use App\Models\Project;
use App\Models\Role;
use App\Models\User;
use App\Support\XlsxWorkbook;
use Database\Seeders\ReferenceDataSeeder;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class PoAssetEntryTest extends TestCase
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

    public function test_po_units_are_listed_and_a_draft_is_restored(): void
    {
        $this->signIn($this->userWithRole('admin'));
        [$po, $item, $location] = $this->order(2);

        $orders = $this->getJson('/api/v1/po-assets?project_id='.$po['project_id'])
            ->assertOk()
            ->json('data');
        $this->assertSame($po['id'], $orders[0]['id']);
        $this->assertSame(2, $orders[0]['unit_count']);

        $sheet = $this->getJson('/api/v1/po-assets/'.$po['id'])->assertOk()->json('data');
        $this->assertCount(2, $sheet['rows']);
        $this->assertStringContainsString('Access Point', $sheet['rows'][0]['product']);
        $this->assertSame('active', $sheet['rows'][0]['active_passive']);

        $this->putJson('/api/v1/po-assets/'.$po['id'].'/draft', [
            'rows' => [[
                'customer_po_item_id' => $item,
                'unit_index' => 1,
                'location_id' => $location->id,
                'serial_number' => 'SN-DRAFT-1',
                'mac_address' => 'aa:bb:cc:dd:ee:01',
                'warranty_start' => '2026-01-01',
                'warranty_end' => '2027-01-01',
            ]],
        ])->assertOk();

        $restored = $this->getJson('/api/v1/po-assets/'.$po['id'])->assertOk()->json('data.rows.0');
        $this->assertSame('SN-DRAFT-1', $restored['serial_number']);
        $this->assertSame($location->id, $restored['location_id']);
        $this->assertFalse($restored['saved']);
    }

    public function test_complete_rows_become_assets_and_are_not_created_twice(): void
    {
        $this->signIn($this->userWithRole('admin'));
        [$po, $item, $location] = $this->order(2);

        $saved = $this->postJson('/api/v1/po-assets/'.$po['id'], [
            'rows' => [
                [
                    'customer_po_item_id' => $item,
                    'unit_index' => 1,
                    'location_id' => $location->id,
                    'serial_number' => 'SN-PO-1',
                    'mac_address' => 'aa:bb:cc:dd:ee:11',
                    'warranty_start' => '2026-01-01',
                    'warranty_end' => '2027-01-01',
                ],
                [
                    'customer_po_item_id' => $item,
                    'unit_index' => 2,
                    'serial_number' => 'SN-PO-2',
                ],
            ],
        ])->assertCreated()->json('data');

        $this->assertSame(1, $saved['created']);
        $this->assertSame('Select a location.', $saved['errors']['rows.'.$item.'.2.location_id']);
        $this->assertTrue($saved['sheet']['rows'][0]['saved']);
        $this->assertFalse($saved['sheet']['rows'][1]['saved']);
        $this->assertSame('SN-PO-2', $saved['sheet']['rows'][1]['serial_number']);

        $optional = $this->postJson('/api/v1/po-assets/'.$po['id'], [
            'rows' => [[
                'customer_po_item_id' => $item,
                'unit_index' => 2,
                'location_id' => $location->id,
                'serial_number' => 'SN-PO-2',
            ]],
        ])->assertCreated()->json('data');
        $this->assertSame(1, $optional['created']);
        $this->assertNull($optional['sheet']['rows'][1]['mac_address']);
        $this->assertNull($optional['sheet']['rows'][1]['warranty_start']);

        $this->postJson('/api/v1/po-assets/'.$po['id'], [
            'rows' => [[
                'customer_po_item_id' => $item,
                'unit_index' => 1,
                'location_id' => $location->id,
                'serial_number' => 'SN-PO-1',
                'mac_address' => 'aa:bb:cc:dd:ee:11',
                'warranty_start' => '2026-01-01',
                'warranty_end' => '2027-01-01',
            ]],
        ])->assertCreated()->assertJsonPath('data.created', 0);

        $this->assertSame(2, Asset::query()->where('customer_po_id', $po['id'])->count());
        $this->assertEquals(2, $this->getJson('/api/v1/customer-pos/'.$po['id'])->json('data.items.0.qty'));
    }

    public function test_partial_serial_entry_is_kept_so_the_same_po_can_be_continued(): void
    {
        $this->signIn($this->userWithRole('admin'));
        [$po, $item, $location] = $this->order(3);

        $saved = $this->postJson('/api/v1/po-assets/'.$po['id'], [
            'rows' => [
                [
                    'customer_po_item_id' => $item,
                    'unit_index' => 1,
                    'location_id' => $location->id,
                    'serial_number' => 'SN-PART-1',
                ],
                [
                    'customer_po_item_id' => $item,
                    'unit_index' => 2,
                    'location_id' => $location->id,
                    'serial_number' => 'SN-PART-2',
                ],
                [
                    'customer_po_item_id' => $item,
                    'unit_index' => 3,
                    'location_id' => $location->id,
                ],
            ],
        ])->assertCreated()->json('data');

        $this->assertSame(2, $saved['created']);
        $this->assertSame([], $saved['errors']);
        $this->assertTrue($saved['sheet']['rows'][0]['saved']);
        $this->assertTrue($saved['sheet']['rows'][1]['saved']);
        $this->assertFalse($saved['sheet']['rows'][2]['saved']);

        $reopened = $this->getJson('/api/v1/po-assets/'.$po['id'])->assertOk()->json('data');
        $this->assertSame('SN-PART-1', $reopened['rows'][0]['serial_number']);
        $this->assertSame('SN-PART-2', $reopened['rows'][1]['serial_number']);
        $this->assertNull($reopened['rows'][2]['serial_number']);
        $this->assertSame($location->id, $reopened['rows'][2]['location_id']);

        $continued = $this->postJson('/api/v1/po-assets/'.$po['id'], [
            'rows' => [[
                'customer_po_item_id' => $item,
                'unit_index' => 3,
                'location_id' => $location->id,
                'serial_number' => 'SN-PART-3',
            ]],
        ])->assertCreated()->json('data');
        $this->assertSame(1, $continued['created']);
        $this->assertSame(3, Asset::query()->where('customer_po_id', $po['id'])->count());
    }

    public function test_incomplete_serial_rows_stay_in_the_draft_when_save_stops_early(): void
    {
        $this->signIn($this->userWithRole('admin'));
        [$po, $item, $location] = $this->order(3);

        $saved = $this->postJson('/api/v1/po-assets/'.$po['id'], [
            'rows' => [
                [
                    'customer_po_item_id' => $item,
                    'unit_index' => 1,
                    'serial_number' => 'SN-DRAFT-KEEP',
                ],
                [
                    'customer_po_item_id' => $item,
                    'unit_index' => 2,
                    'location_id' => $location->id,
                ],
            ],
        ])->assertCreated()->json('data');

        $this->assertSame(0, $saved['created']);
        $this->assertSame('Select a location.', $saved['errors']['rows.'.$item.'.1.location_id']);
        $this->assertArrayNotHasKey('rows.'.$item.'.2.serial_number', $saved['errors']);

        $reopened = $this->getJson('/api/v1/po-assets/'.$po['id'])->assertOk()->json('data.rows');
        $this->assertSame('SN-DRAFT-KEEP', $reopened[0]['serial_number']);
        $this->assertFalse($reopened[0]['saved']);
        $this->assertSame($location->id, $reopened[1]['location_id']);
    }

    public function test_excel_lists_every_unit_and_upload_fills_the_draft(): void
    {
        $this->signIn($this->userWithRole('admin'));
        [$po, $item] = $this->order(3);

        $content = $this->get('/api/v1/po-assets/'.$po['id'].'/excel')
            ->assertOk()
            ->streamedContent();
        $this->assertStringStartsWith('PK', $content);

        $path = tempnam(sys_get_temp_dir(), 'poa').'.xlsx';
        file_put_contents($path, $content);
        $rows = XlsxWorkbook::read($path, 'Incoming Assets');
        @unlink($path);

        $this->assertSame('Unit', $rows[0]['values'][0]);
        $this->assertSame('Serial number', $rows[0]['values'][4]);
        $this->assertNotContains('Line id', $rows[0]['values']);
        $this->assertCount(4, $rows);
        $this->assertSame('1', $rows[1]['values'][0]);
        $this->assertSame('Network', $rows[1]['values'][1]);
        $this->assertSame('AP', $rows[1]['values'][2]);
        $this->assertStringContainsString('Access Point', $rows[1]['values'][3]);
        $this->assertStringNotContainsString('PRD-', $rows[1]['values'][3]);
        $this->assertSame('3', $rows[3]['values'][0]);

        $upload = $this->sheet([
            ['1', 'Network', 'AP', 'Cisco · Access Point · CW9176', 'SN-XLS-1', 'AA:BB:CC:DD:EE:01', '01/01/2026', '01/01/2027', 'No'],
            ['2', 'Network', 'AP', 'Cisco · Access Point · CW9176', 'SN-XLS-2', 'AA:BB:CC:DD:EE:02', '02/01/2026', '02/01/2027', 'No'],
            ['9', 'Network', 'AP', 'Cisco · Access Point · CW9176', 'SN-XLS-9', 'AA:BB:CC:DD:EE:09', '01/01/2026', '01/01/2027', 'No'],
        ]);

        $result = $this->post('/api/v1/po-assets/'.$po['id'].'/excel', ['file' => $upload], ['Accept' => 'application/json'])
            ->assertOk()
            ->json('data');

        $this->assertSame(2, $result['filled']);
        $this->assertSame('This row does not match a unit on this PO. Download the sheet again and keep Unit, Category, Sub category, and Product unchanged.', $result['errors'][0]['message']);
        $this->assertSame('SN-XLS-1', $result['sheet']['rows'][0]['serial_number']);
        $this->assertSame('AA:BB:CC:DD:EE:01', $result['sheet']['rows'][0]['mac_address']);
        $this->assertSame('2026-01-01', $result['sheet']['rows'][0]['warranty_start']);
        $this->assertSame('2027-01-01', $result['sheet']['rows'][0]['warranty_end']);
        $this->assertSame('SN-XLS-2', $result['sheet']['rows'][1]['serial_number']);
        $this->assertNull($result['sheet']['rows'][2]['serial_number']);

        $restored = $this->getJson('/api/v1/po-assets/'.$po['id'])->assertOk()->json('data.rows.0');
        $this->assertSame('SN-XLS-1', $restored['serial_number']);
    }

    public function test_excel_upload_leaves_saved_units_unchanged(): void
    {
        $this->signIn($this->userWithRole('admin'));
        [$po, $item, $location] = $this->order(1);

        $this->postJson('/api/v1/po-assets/'.$po['id'], [
            'rows' => [[
                'customer_po_item_id' => $item,
                'unit_index' => 1,
                'location_id' => $location->id,
                'serial_number' => 'SN-SAVED',
                'mac_address' => 'aa:bb:cc:dd:ee:21',
                'warranty_start' => '2026-01-01',
                'warranty_end' => '2027-01-01',
            ]],
        ])->assertCreated();

        $upload = $this->sheet([
            ['1', 'Network', 'AP', 'Cisco · Access Point · CW9176', 'SN-CHANGED', 'AA:BB:CC:DD:EE:99', '01/02/2026', '01/02/2027', 'Yes'],
        ]);

        $result = $this->post('/api/v1/po-assets/'.$po['id'].'/excel', ['file' => $upload], ['Accept' => 'application/json'])
            ->assertOk()
            ->json('data');

        $this->assertSame(0, $result['filled']);
        $this->assertSame(1, $result['skipped_saved']);
        $this->assertSame('SN-SAVED', $result['sheet']['rows'][0]['serial_number']);
        $this->assertSame(1, Asset::query()->where('serial_number', 'SN-SAVED')->count());
    }

    public function test_additional_part_code_units_are_listed_for_serial_entry(): void
    {
        $this->signIn($this->userWithRole('admin'));
        [$po, $item, $location] = $this->order(2);
        $extra = $this->extraProduct();

        $this->postJson('/api/v1/po-assets/'.$po['id'].'/receipts', [
            'customer_po_item_id' => $item,
            'received_qty' => 2,
        ])->assertCreated();

        $this->postJson('/api/v1/po-assets/'.$po['id'].'/receipts', [
            'product_type_id' => $extra->id,
            'received_qty' => 2,
            'remarks' => 'Additional part code',
        ])->assertCreated();

        $sheet = $this->getJson('/api/v1/po-assets/'.$po['id'])->assertOk()->json('data');
        $extraRows = collect($sheet['rows'])->where('product_type_id', $extra->id)->values();
        $this->assertCount(4, $sheet['rows']);
        $this->assertCount(2, $extraRows);
        $this->assertNull($extraRows[0]['customer_po_item_id']);
        $this->assertSame('extra.'.$extra->id.'.1', $extraRows[0]['row_key']);
        $this->assertNull($extraRows[0]['ownership']);
        $this->assertNull($extraRows[0]['usage_status']);
        $this->assertStringContainsString('Switch', $extraRows[0]['product']);
        $this->assertFalse($extraRows[0]['saved']);

        $this->putJson('/api/v1/po-assets/'.$po['id'].'/draft', [
            'rows' => [[
                'customer_po_item_id' => null,
                'product_type_id' => $extra->id,
                'unit_index' => 1,
                'location_id' => $location->id,
                'serial_number' => 'SN-EXTRA-DRAFT',
                'mac_address' => 'aa:bb:cc:dd:ee:31',
                'warranty_start' => '2026-01-01',
                'warranty_end' => '2027-01-01',
            ]],
        ])->assertOk();

        $restored = collect($this->getJson('/api/v1/po-assets/'.$po['id'])->json('data.rows'))
            ->firstWhere('row_key', 'extra.'.$extra->id.'.1');
        $this->assertSame('SN-EXTRA-DRAFT', $restored['serial_number']);

        $saved = $this->postJson('/api/v1/po-assets/'.$po['id'], [
            'rows' => [[
                'customer_po_item_id' => null,
                'product_type_id' => $extra->id,
                'unit_index' => 1,
                'location_id' => $location->id,
                'serial_number' => 'SN-EXTRA-1',
                'mac_address' => 'aa:bb:cc:dd:ee:32',
                'warranty_start' => '2026-01-01',
                'warranty_end' => '2027-01-01',
            ]],
        ])->assertCreated()->json('data');

        $this->assertSame(1, $saved['created']);
        $asset = Asset::query()->where('serial_number', 'SN-EXTRA-1')->firstOrFail();
        $this->assertSame($po['id'], $asset->customer_po_id);
        $this->assertNull($asset->customer_po_item_id);
        $this->assertSame($extra->id, $asset->product_type_id);
        $this->assertSame('customer', $asset->ownership);
        $this->assertSame('installed', $asset->usage_status);
        $this->assertEquals(2, $this->getJson('/api/v1/customer-pos/'.$po['id'])->json('data.items.0.qty'));

        $receiptId = collect($this->getJson('/api/v1/po-assets/'.$po['id'].'/reconciliation')->json('data.lines'))
            ->firstWhere('extra', true)['receipts'][0]['id'];
        $this->putJson('/api/v1/po-assets/'.$po['id'].'/receipts/'.$receiptId, [
            'received_qty' => 0.5,
        ])->assertUnprocessable();
    }

    public function test_viewer_cannot_open_po_asset_entry(): void
    {
        $this->signIn($this->userWithRole('viewer'));

        $this->getJson('/api/v1/po-assets?project_id=1')->assertForbidden();
    }

    /**
     * @param  list<list<string>>  $lines
     */
    private function sheet(array $lines): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'poa').'.xlsx';
        XlsxWorkbook::write($path, [[
            'name' => 'Incoming Assets',
            'rows' => [
                ['Unit', 'Category', 'Sub category', 'Product', 'Serial number', 'MAC address', 'Warranty start', 'Warranty end', 'Saved'],
                ...$lines,
            ],
        ]]);

        return new UploadedFile($path, 'incoming-assets.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    }

    /**
     * @return array{0: array<string, mixed>, 1: int, 2: Location}
     */
    private function order(int $qty): array
    {
        $product = $this->productType();
        $customer = Customer::query()->create(['name' => 'CPWD', 'code' => 'CPWD', 'status' => 'active']);
        $endCustomer = EndCustomer::query()->create(['name' => 'Site', 'code' => 'SITE', 'status' => 'active']);
        $project = Project::query()->create(['name' => 'Metro', 'code' => 'MET', 'status' => 'active']);
        $location = Location::query()->create(['type' => 'country', 'name' => 'India', 'status' => 'active']);

        $po = $this->postJson('/api/v1/customer-pos', [
            'purchase_order_number' => 'PO-ASSET-1',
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

    private function productType(): ProductType
    {
        $category = Category::query()->create(['name' => 'Network', 'status' => 'active']);
        $subcategory = $category->subcategories()->create(['name' => 'AP', 'status' => 'active']);
        $manufacturer = Manufacturer::query()->create(['name' => 'Cisco', 'status' => 'active']);
        $model = $manufacturer->equipmentModels()->create(['name' => 'CW9176', 'status' => 'active']);

        return ProductType::query()->create([
            'product_number' => 'PRD-000901',
            'name' => 'Access Point',
            'category_id' => $category->id,
            'subcategory_id' => $subcategory->id,
            'manufacturer_id' => $manufacturer->id,
            'model_id' => $model->id,
            'status' => 'active',
        ]);
    }

    private function extraProduct(): ProductType
    {
        $category = Category::query()->firstOrCreate(['name' => 'Network'], ['status' => 'active']);
        $subcategory = $category->subcategories()->firstOrCreate(['name' => 'Switch'], ['status' => 'active']);
        $manufacturer = Manufacturer::query()->firstOrCreate(['name' => 'Cisco'], ['status' => 'active']);
        $model = $manufacturer->equipmentModels()->firstOrCreate(['name' => 'C9300'], ['status' => 'active']);

        return ProductType::query()->create([
            'product_number' => 'PRD-000902',
            'name' => 'Switch',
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
