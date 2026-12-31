<?php

namespace Tests\Feature;

use App\Models\Asset;
use App\Models\Category;
use App\Models\Customer;
use App\Models\EndCustomer;
use App\Models\Location;
use App\Models\Manufacturer;
use App\Models\PoSpareBinding;
use App\Models\ProductType;
use App\Models\Project;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\ReferenceDataSeeder;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PoSpareUsageTest extends TestCase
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

    public function test_saved_serials_are_marked_after_entry_and_spares_can_move_to_a_new_po(): void
    {
        $this->signIn($this->userWithRole('admin'));
        $location = Location::query()->create(['type' => 'country', 'name' => 'India', 'status' => 'active']);
        $product = $this->productType();
        [$firstPo, $firstItem] = $this->order('PO-SPARE-1', 'Alpha', $product, 2);
        [$secondPo, $secondItem] = $this->order('PO-SPARE-2', 'Beta', $product, 2);

        $this->postJson('/api/v1/po-assets/'.$firstPo['id'].'/receipts', [
            'customer_po_item_id' => $firstItem,
            'received_qty' => 3,
        ])->assertCreated();

        $saved = $this->postJson('/api/v1/po-assets/'.$firstPo['id'], [
            'rows' => [
                $this->unit($firstItem, 1, $location->id, 'SN-A', 'aa:bb:cc:dd:ee:01'),
                $this->unit($firstItem, 2, $location->id, 'SN-B', 'aa:bb:cc:dd:ee:02'),
                $this->unit($firstItem, 3, $location->id, 'SN-C', 'aa:bb:cc:dd:ee:03'),
            ],
        ])->assertCreated()->json('data');

        $this->assertSame(3, $saved['created']);
        $this->assertSame('installed', $saved['sheet']['rows'][0]['usage_status']);
        $this->assertSame('installed', Asset::query()->where('serial_number', 'SN-C')->value('usage_status'));

        $assets = Asset::query()->where('customer_po_id', $firstPo['id'])->orderBy('po_unit_index')->get();
        $marked = $this->putJson('/api/v1/po-assets/'.$firstPo['id'].'/usage', [
            'rows' => [
                ['asset_id' => $assets[2]->id, 'usage_status' => 'spare'],
            ],
        ])->assertOk()->json('data.sheet');

        $this->assertSame('installed', $marked['rows'][0]['usage_status']);
        $this->assertSame('spare', $marked['rows'][2]['usage_status']);
        $this->assertSame('nst', Asset::query()->where('serial_number', 'SN-C')->value('ownership'));
        $this->assertSame(1, $this->getJson('/api/v1/dashboard')->json('spare'));

        $available = $this->getJson('/api/v1/po-assets/'.$secondPo['id'].'/spares')->assertOk()->json('data.0');
        $this->assertSame(1, $available['spare_count']);
        $this->assertSame('SN-C', $available['spares'][0]['serial_number']);
        $this->assertSame('India', $available['spares'][0]['location']);
        $this->assertSame('Alpha', $available['spares'][0]['project']);
        $this->assertSame('PO-SPARE-1', $available['spares'][0]['ordered_po']);

        $this->postJson('/api/v1/po-assets/'.$secondPo['id'].'/receipts', [
            'customer_po_item_id' => $secondItem,
            'received_qty' => 1,
        ])->assertCreated();

        $before = $this->getJson('/api/v1/po-assets/'.$secondPo['id'].'/reconciliation')->assertOk()->json('data');
        $this->assertEquals(1, $before['summary']['missing_qty']);

        $bound = $this->postJson('/api/v1/po-assets/'.$secondPo['id'].'/spares', [
            'customer_po_item_id' => $secondItem,
            'asset_ids' => [$assets[2]->id],
            'location_id' => $location->id,
        ])->assertOk()->json('data');

        $this->assertEquals(0, $bound['reconciliation']['summary']['missing_qty']);
        $this->assertEquals(1, $bound['reconciliation']['summary']['bound_spare_qty']);
        $this->assertEquals(2, $this->getJson('/api/v1/customer-pos/'.$secondPo['id'])->json('data.items.0.qty'));
        $this->assertSame('installed', Asset::query()->where('serial_number', 'SN-C')->value('usage_status'));
        $this->assertSame($secondPo['project_id'], Asset::query()->where('serial_number', 'SN-C')->value('project_id'));
        $this->assertSame(0, $this->getJson('/api/v1/dashboard')->json('spare'));
        $boundRow = collect($bound['sheet']['rows'])->first(fn (array $row) => ($row['serial_number'] ?? null) === 'SN-C' && $row['bound_spare'] === true);
        $this->assertNotNull($boundRow);
        $this->assertSame('PO-SPARE-1', $boundRow['origin_po_number']);
        $this->assertSame('PO-SPARE-2', $boundRow['connected_po_number']);
        $this->assertCount(1, collect($bound['sheet']['rows'])->where('bound_spare', false));
        $this->assertEquals(0, $bound['reconciliation']['summary']['customer_owned']);
        $this->assertEquals(1, $bound['reconciliation']['summary']['nst_owned']);

        $tracked = $this->getJson('/api/v1/assets/'.$assets[2]->id)->assertOk()->json('data');
        $this->assertSame('PO-SPARE-1', $tracked['ordered_po']['name']);
        $this->assertSame('PO-SPARE-2', $tracked['connected_po']['name']);
        $this->assertSame($assets[2]->id, collect($this->getJson('/api/v1/assets?search=PO-SPARE-2')->assertOk()->json('data'))->firstWhere('id', $assets[2]->id)['id'] ?? null);

        $origin = $this->getJson('/api/v1/po-assets/'.$firstPo['id'])->assertOk()->json('data.rows.2');
        $this->assertTrue($origin['bound_away']);
        $this->assertSame('PO-SPARE-1', $origin['origin_po_number']);
        $this->assertSame('PO-SPARE-2', $origin['connected_po_number']);
        $this->assertSame('PO-SPARE-2', $origin['bound_po_number']);

        $this->putJson('/api/v1/po-assets/'.$secondPo['id'].'/usage', [
            'rows' => [['asset_id' => $assets[2]->id, 'usage_status' => 'installed']],
        ])->assertOk();
        $this->assertSame('installed', Asset::query()->where('serial_number', 'SN-C')->value('usage_status'));
        $this->assertSame(1, Asset::query()->where('serial_number', 'SN-C')->count());
    }

    public function test_remaining_po_quantity_is_filled_from_spare_without_extra_received_rows(): void
    {
        $this->signIn($this->userWithRole('admin'));
        $location = Location::query()->create(['type' => 'country', 'name' => 'India', 'status' => 'active']);
        $product = $this->productType();
        [$stockPo, $stockItem] = $this->order('PO-SPARE-STOCK', 'Stock', $product, 2);
        [$newPo, $newItem] = $this->order('PO-SPARE-NEW', 'Site', $product, 4);

        $this->postJson('/api/v1/po-assets/'.$stockPo['id'].'/receipts', [
            'customer_po_item_id' => $stockItem,
            'received_qty' => 3,
        ])->assertCreated();
        $this->postJson('/api/v1/po-assets/'.$stockPo['id'], [
            'rows' => [
                $this->unit($stockItem, 1, $location->id, 'SN-SPARE-1', 'aa:bb:cc:dd:ee:11'),
                $this->unit($stockItem, 2, $location->id, 'SN-SPARE-2', 'aa:bb:cc:dd:ee:12'),
                $this->unit($stockItem, 3, $location->id, 'SN-SPARE-3', 'aa:bb:cc:dd:ee:13'),
            ],
        ])->assertCreated();
        $stockAssets = Asset::query()->where('customer_po_id', $stockPo['id'])->orderBy('po_unit_index')->get();
        $this->putJson('/api/v1/po-assets/'.$stockPo['id'].'/usage', [
            'rows' => [
                ['asset_id' => $stockAssets[0]->id, 'usage_status' => 'spare'],
                ['asset_id' => $stockAssets[1]->id, 'usage_status' => 'spare'],
                ['asset_id' => $stockAssets[2]->id, 'usage_status' => 'spare'],
            ],
        ])->assertOk();

        $this->postJson('/api/v1/po-assets/'.$newPo['id'].'/receipts', [
            'customer_po_item_id' => $newItem,
            'received_qty' => 2,
        ])->assertCreated();

        $sheet = $this->getJson('/api/v1/po-assets/'.$newPo['id'])->assertOk()->json('data');
        $this->assertCount(2, $sheet['rows']);
        $this->assertEquals(2, $sheet['reconciliation']['summary']['missing_qty']);
        $available = $this->getJson('/api/v1/po-assets/'.$newPo['id'].'/spares')->assertOk()->json('data.0');
        $this->assertEquals(2, $available['remaining_qty']);
        $this->assertSame(3, $available['spare_count']);

        $this->postJson('/api/v1/po-assets/'.$newPo['id'].'/spares', [
            'customer_po_item_id' => $newItem,
            'asset_ids' => [$stockAssets[0]->id, $stockAssets[1]->id],
            'location_id' => $location->id,
        ])->assertOk();

        $bound = $this->getJson('/api/v1/po-assets/'.$newPo['id'])->assertOk()->json('data');
        $this->assertCount(4, $bound['rows']);
        $this->assertCount(2, collect($bound['rows'])->where('bound_spare', false));
        $this->assertCount(2, collect($bound['rows'])->where('bound_spare', true));
        $this->assertEquals(4, $bound['reconciliation']['summary']['po_qty']);
        $this->assertEquals(2, $bound['reconciliation']['summary']['received_qty']);
        $this->assertEquals(2, $bound['reconciliation']['summary']['bound_spare_qty']);
        $this->assertEquals(0, $bound['reconciliation']['summary']['missing_qty']);
        $this->assertEquals(0, $bound['reconciliation']['summary']['additional_qty']);
        $this->assertEquals(0, $bound['reconciliation']['summary']['customer_owned']);
        $this->assertEquals(2, $bound['reconciliation']['summary']['nst_owned']);
        $this->assertEquals(4, $this->getJson('/api/v1/customer-pos/'.$newPo['id'])->json('data.items.0.qty'));

        $this->postJson('/api/v1/po-assets/'.$newPo['id'].'/spares', [
            'customer_po_item_id' => $newItem,
            'asset_ids' => [$stockAssets[2]->id],
        ])->assertUnprocessable()->assertJsonValidationErrors(['asset_ids']);
        $this->assertEquals(0, $this->getJson('/api/v1/po-assets/'.$newPo['id'].'/spares')->json('data.0.remaining_qty'));
        $this->assertCount(4, $this->getJson('/api/v1/po-assets/'.$newPo['id'])->json('data.rows'));
    }

    public function test_marking_a_received_serial_spare_updates_customer_and_nst_quantity(): void
    {
        $this->signIn($this->userWithRole('admin'));
        $location = Location::query()->create(['type' => 'country', 'name' => 'India', 'status' => 'active']);
        $product = $this->productType();
        [$po, $item] = $this->order('PO-SPARE-OWN', 'Own site', $product, 2);

        $this->postJson('/api/v1/po-assets/'.$po['id'].'/receipts', [
            'customer_po_item_id' => $item,
            'received_qty' => 2,
        ])->assertCreated();
        $this->postJson('/api/v1/po-assets/'.$po['id'], [
            'rows' => [
                $this->unit($item, 1, $location->id, 'SN-OWN-1', 'aa:bb:cc:dd:ee:41'),
                $this->unit($item, 2, $location->id, 'SN-OWN-2', 'aa:bb:cc:dd:ee:42'),
            ],
        ])->assertCreated();

        $asset = Asset::query()->where('serial_number', 'SN-OWN-2')->firstOrFail();
        $this->putJson('/api/v1/po-assets/'.$po['id'].'/usage', [
            'rows' => [['asset_id' => $asset->id, 'usage_status' => 'spare']],
        ])->assertOk();

        $summary = $this->getJson('/api/v1/po-assets/'.$po['id'].'/reconciliation')->assertOk()->json('data.summary');
        $this->assertEquals(2, $summary['po_qty']);
        $this->assertEquals(2, $summary['received_qty']);
        $this->assertEquals(1, $summary['customer_owned']);
        $this->assertEquals(1, $summary['nst_owned']);
        $this->assertSame('nst', $asset->fresh()->ownership);

        $this->putJson('/api/v1/po-assets/'.$po['id'].'/usage', [
            'rows' => [['asset_id' => $asset->id, 'usage_status' => 'installed']],
        ])->assertOk();
        $this->assertSame('customer', $asset->fresh()->ownership);
        $this->assertEquals(2, $this->getJson('/api/v1/po-assets/'.$po['id'].'/reconciliation')->json('data.summary.customer_owned'));
        $this->assertEquals(0, $this->getJson('/api/v1/po-assets/'.$po['id'].'/reconciliation')->json('data.summary.nst_owned'));
    }

    public function test_spare_can_fill_a_new_po_before_receipts_without_extra_serial_rows(): void
    {
        $this->signIn($this->userWithRole('admin'));
        $location = Location::query()->create(['type' => 'country', 'name' => 'India', 'status' => 'active']);
        $product = $this->productType();
        [$stockPo, $stockItem] = $this->order('PO-SPARE-PRE-STOCK', 'Pre stock', $product, 1);
        [$newPo, $newItem] = $this->order('PO-SPARE-PRE-NEW', 'Pre site', $product, 2);

        $this->postJson('/api/v1/po-assets/'.$stockPo['id'].'/receipts', [
            'customer_po_item_id' => $stockItem,
            'received_qty' => 2,
        ])->assertCreated();
        $this->postJson('/api/v1/po-assets/'.$stockPo['id'], [
            'rows' => [
                $this->unit($stockItem, 1, $location->id, 'SN-PRE-1', 'aa:bb:cc:dd:ee:51'),
                $this->unit($stockItem, 2, $location->id, 'SN-PRE-2', 'aa:bb:cc:dd:ee:52'),
            ],
        ])->assertCreated();
        $spare = Asset::query()->where('serial_number', 'SN-PRE-2')->firstOrFail();
        $this->putJson('/api/v1/po-assets/'.$stockPo['id'].'/usage', [
            'rows' => [['asset_id' => $spare->id, 'usage_status' => 'spare']],
        ])->assertOk();

        $this->postJson('/api/v1/po-assets/'.$newPo['id'].'/spares', [
            'customer_po_item_id' => $newItem,
            'asset_ids' => [$spare->id],
            'location_id' => $location->id,
        ])->assertOk();

        $sheet = $this->getJson('/api/v1/po-assets/'.$newPo['id'])->assertOk()->json('data');
        $this->assertCount(2, $sheet['rows']);
        $this->assertCount(1, collect($sheet['rows'])->where('bound_spare', true));
        $this->assertCount(1, collect($sheet['rows'])->where('bound_spare', false));
        $this->assertSame('SN-PRE-2', collect($sheet['rows'])->firstWhere('bound_spare', true)['serial_number']);
        $this->assertSame('aa:bb:cc:dd:ee:52', collect($sheet['rows'])->firstWhere('bound_spare', true)['mac_address']);
        $this->assertEquals(2, $sheet['reconciliation']['summary']['po_qty']);
        $this->assertEquals(1, $sheet['reconciliation']['summary']['bound_spare_qty']);
        $this->assertEquals(1, $sheet['reconciliation']['summary']['missing_qty']);
        $this->assertEquals(1, $sheet['reconciliation']['summary']['nst_owned']);
        $this->assertEquals(2, $this->getJson('/api/v1/customer-pos/'.$newPo['id'])->json('data.items.0.qty'));
        $this->assertSame(0, $this->getJson('/api/v1/dashboard')->json('spare'));
    }

    public function test_later_receipts_return_unneeded_bound_spare_to_nst_stock(): void
    {
        $this->signIn($this->userWithRole('admin'));
        $location = Location::query()->create(['type' => 'country', 'name' => 'India', 'status' => 'active']);
        $product = $this->productType();
        [$stockPo, $stockItem] = $this->order('PO-SPARE-LATE-STOCK', 'Late stock', $product, 1);
        [$newPo, $newItem] = $this->order('PO-SPARE-LATE-NEW', 'Late site', $product, 2);

        $this->postJson('/api/v1/po-assets/'.$stockPo['id'].'/receipts', [
            'customer_po_item_id' => $stockItem,
            'received_qty' => 2,
        ])->assertCreated();
        $this->postJson('/api/v1/po-assets/'.$stockPo['id'], [
            'rows' => [
                $this->unit($stockItem, 1, $location->id, 'SN-LATE-1', 'aa:bb:cc:dd:ee:61'),
                $this->unit($stockItem, 2, $location->id, 'SN-LATE-2', 'aa:bb:cc:dd:ee:62'),
            ],
        ])->assertCreated();
        $spare = Asset::query()->where('serial_number', 'SN-LATE-2')->firstOrFail();
        $this->putJson('/api/v1/po-assets/'.$stockPo['id'].'/usage', [
            'rows' => [['asset_id' => $spare->id, 'usage_status' => 'spare']],
        ])->assertOk();

        $this->postJson('/api/v1/po-assets/'.$newPo['id'].'/receipts', [
            'customer_po_item_id' => $newItem,
            'received_qty' => 1,
        ])->assertCreated();
        $this->postJson('/api/v1/po-assets/'.$newPo['id'].'/spares', [
            'customer_po_item_id' => $newItem,
            'asset_ids' => [$spare->id],
        ])->assertOk();

        $this->postJson('/api/v1/po-assets/'.$newPo['id'].'/receipts', [
            'customer_po_item_id' => $newItem,
            'received_qty' => 1,
        ])->assertCreated();

        $sheet = $this->getJson('/api/v1/po-assets/'.$newPo['id'])->assertOk()->json('data');
        $this->assertCount(2, $sheet['rows']);
        $this->assertCount(0, collect($sheet['rows'])->where('bound_spare', true));
        $this->assertEquals(2, $sheet['reconciliation']['summary']['po_qty']);
        $this->assertEquals(2, $sheet['reconciliation']['summary']['received_qty']);
        $this->assertEquals(0, $sheet['reconciliation']['summary']['bound_spare_qty']);
        $this->assertEquals(0, $sheet['reconciliation']['summary']['missing_qty']);
        $this->assertEquals(0, $sheet['reconciliation']['summary']['customer_owned']);
        $this->assertEquals(0, $sheet['reconciliation']['summary']['nst_owned']);
        $this->assertSame('spare', $spare->fresh()->usage_status);
        $this->assertSame('nst', $spare->fresh()->ownership);
        $this->assertSame(1, $this->getJson('/api/v1/dashboard')->json('spare'));
        $this->assertNull(PoSpareBinding::query()->where('asset_id', $spare->id)->first());
    }

    public function test_additional_serial_becomes_nst_only_after_it_is_marked_spare(): void
    {
        $this->signIn($this->userWithRole('admin'));
        $location = Location::query()->create(['type' => 'country', 'name' => 'India', 'status' => 'active']);
        $product = $this->productType();
        [$po, $item] = $this->order('PO-SPARE-EXTRA-OWN', 'Extra site', $product, 1);

        $this->postJson('/api/v1/po-assets/'.$po['id'].'/receipts', [
            'customer_po_item_id' => $item,
            'received_qty' => 2,
        ])->assertCreated();
        $this->postJson('/api/v1/po-assets/'.$po['id'], [
            'rows' => [
                $this->unit($item, 1, $location->id, 'SN-EXTRA-OWN-1', 'aa:bb:cc:dd:ee:71'),
                $this->unit($item, 2, $location->id, 'SN-EXTRA-OWN-2', 'aa:bb:cc:dd:ee:72'),
            ],
        ])->assertCreated();

        $extra = Asset::query()->where('serial_number', 'SN-EXTRA-OWN-2')->firstOrFail();
        $this->assertSame('installed', $extra->usage_status);
        $this->assertSame('customer', $extra->ownership);
        $this->assertEquals(2, $this->getJson('/api/v1/po-assets/'.$po['id'].'/reconciliation')->json('data.summary.customer_owned'));
        $this->assertEquals(0, $this->getJson('/api/v1/po-assets/'.$po['id'].'/reconciliation')->json('data.summary.nst_owned'));

        $this->putJson('/api/v1/po-assets/'.$po['id'].'/usage', [
            'rows' => [['asset_id' => $extra->id, 'usage_status' => 'spare']],
        ])->assertOk();
        $this->assertSame('spare', $extra->fresh()->usage_status);
        $this->assertSame('nst', $extra->fresh()->ownership);
        $this->assertEquals(1, $this->getJson('/api/v1/po-assets/'.$po['id'].'/reconciliation')->json('data.summary.customer_owned'));
        $this->assertEquals(1, $this->getJson('/api/v1/po-assets/'.$po['id'].'/reconciliation')->json('data.summary.nst_owned'));

        $this->putJson('/api/v1/po-assets/'.$po['id'].'/usage', [
            'rows' => [['asset_id' => $extra->id, 'usage_status' => 'installed']],
        ])->assertOk();

        $this->assertSame('installed', $extra->fresh()->usage_status);
        $this->assertSame('customer', $extra->fresh()->ownership);
        $this->assertEquals(2, $this->getJson('/api/v1/po-assets/'.$po['id'].'/reconciliation')->json('data.summary.customer_owned'));
        $this->assertEquals(0, $this->getJson('/api/v1/po-assets/'.$po['id'].'/reconciliation')->json('data.summary.nst_owned'));
    }

    public function test_unbinding_a_spare_restores_its_original_location_project_and_customer(): void
    {
        $this->signIn($this->userWithRole('admin'));
        $originLocation = Location::query()->create(['type' => 'site', 'name' => 'Warehouse', 'status' => 'active']);
        $otherLocation = Location::query()->create(['type' => 'site', 'name' => 'Site rack', 'status' => 'active']);
        $product = $this->productType();
        [$stockPo, $stockItem] = $this->order('PO-SPARE-ORIGIN', 'Stockyard', $product, 1);
        [$sameLocationPo, $sameLocationItem] = $this->order('PO-SPARE-SAMELOC', 'Same site', $product, 2);
        [$movedPo, $movedItem] = $this->order('PO-SPARE-MOVED', 'Moved site', $product, 2);

        $this->postJson('/api/v1/po-assets/'.$stockPo['id'].'/receipts', [
            'customer_po_item_id' => $stockItem,
            'received_qty' => 2,
        ])->assertCreated();
        $this->postJson('/api/v1/po-assets/'.$stockPo['id'], [
            'rows' => [
                $this->unit($stockItem, 1, $originLocation->id, 'SN-KEEP-LOC', 'aa:bb:cc:dd:ee:21'),
                $this->unit($stockItem, 2, $originLocation->id, 'SN-MOVE-LOC', 'aa:bb:cc:dd:ee:22'),
            ],
        ])->assertCreated();

        $keep = Asset::query()->where('serial_number', 'SN-KEEP-LOC')->firstOrFail();
        $moved = Asset::query()->where('serial_number', 'SN-MOVE-LOC')->firstOrFail();
        $this->putJson('/api/v1/po-assets/'.$stockPo['id'].'/usage', [
            'rows' => [
                ['asset_id' => $keep->id, 'usage_status' => 'spare'],
                ['asset_id' => $moved->id, 'usage_status' => 'spare'],
            ],
        ])->assertOk();

        $keepOrigin = $keep->fresh();
        $movedOrigin = $moved->fresh();

        $this->postJson('/api/v1/po-assets/'.$sameLocationPo['id'].'/receipts', [
            'customer_po_item_id' => $sameLocationItem,
            'received_qty' => 1,
        ])->assertCreated();
        $this->postJson('/api/v1/po-assets/'.$sameLocationPo['id'].'/spares', [
            'customer_po_item_id' => $sameLocationItem,
            'asset_ids' => [$keep->id],
        ])->assertOk();

        $this->assertSame($originLocation->id, $keep->fresh()->location_id);
        $this->assertSame($originLocation->id, PoSpareBinding::query()->where('asset_id', $keep->id)->value('origin_location_id'));
        $this->assertEquals(0, $this->getJson('/api/v1/po-assets/'.$sameLocationPo['id'].'/reconciliation')->json('data.summary.missing_qty'));
        $this->assertEquals(1, $this->getJson('/api/v1/po-assets/'.$sameLocationPo['id'].'/reconciliation')->json('data.summary.bound_spare_qty'));

        $this->deleteJson('/api/v1/po-assets/'.$sameLocationPo['id'].'/spares/'.$keep->id)->assertOk();
        $keepReleased = $keep->fresh();
        $this->assertSame($keepOrigin->location_id, $keepReleased->location_id);
        $this->assertSame($keepOrigin->project_id, $keepReleased->project_id);
        $this->assertSame($keepOrigin->customer_id, $keepReleased->customer_id);
        $this->assertSame('spare', $keepReleased->usage_status);
        $this->assertSame('nst', $keepReleased->ownership);
        $this->assertEquals(1, $this->getJson('/api/v1/po-assets/'.$sameLocationPo['id'].'/reconciliation')->json('data.summary.missing_qty'));
        $this->assertEquals(0, $this->getJson('/api/v1/po-assets/'.$sameLocationPo['id'].'/reconciliation')->json('data.summary.bound_spare_qty'));

        $this->postJson('/api/v1/po-assets/'.$movedPo['id'].'/receipts', [
            'customer_po_item_id' => $movedItem,
            'received_qty' => 1,
        ])->assertCreated();
        $this->postJson('/api/v1/po-assets/'.$movedPo['id'].'/spares', [
            'customer_po_item_id' => $movedItem,
            'asset_ids' => [$moved->id],
            'location_id' => $otherLocation->id,
        ])->assertOk();

        $this->assertSame($otherLocation->id, $moved->fresh()->location_id);
        $this->assertSame($originLocation->id, PoSpareBinding::query()->where('asset_id', $moved->id)->value('origin_location_id'));
        $this->deleteJson('/api/v1/locations/'.$originLocation->id)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['record']);

        $this->deleteJson('/api/v1/po-assets/'.$movedPo['id'].'/spares/'.$moved->id)->assertOk();
        $movedReleased = $moved->fresh();
        $this->assertSame($movedOrigin->location_id, $movedReleased->location_id);
        $this->assertSame($movedOrigin->project_id, $movedReleased->project_id);
        $this->assertSame($movedOrigin->customer_id, $movedReleased->customer_id);
        $this->assertSame('spare', $movedReleased->usage_status);
        $this->assertSame('nst', $movedReleased->ownership);
        $this->assertEquals(1, $this->getJson('/api/v1/po-assets/'.$movedPo['id'].'/reconciliation')->json('data.summary.missing_qty'));
    }

    public function test_existing_spare_bindings_with_null_origin_location_can_still_be_unbound(): void
    {
        $this->signIn($this->userWithRole('admin'));
        $location = Location::query()->create(['type' => 'site', 'name' => 'Legacy store', 'status' => 'active']);
        $product = $this->productType();
        [$stockPo, $stockItem] = $this->order('PO-SPARE-LEGACY', 'Legacy stock', $product, 1);
        [$newPo, $newItem] = $this->order('PO-SPARE-LEGACY-NEW', 'Legacy site', $product, 2);

        $this->postJson('/api/v1/po-assets/'.$stockPo['id'].'/receipts', [
            'customer_po_item_id' => $stockItem,
            'received_qty' => 2,
        ])->assertCreated();
        $this->postJson('/api/v1/po-assets/'.$stockPo['id'], [
            'rows' => [
                $this->unit($stockItem, 1, $location->id, 'SN-LEGACY', 'aa:bb:cc:dd:ee:31'),
                $this->unit($stockItem, 2, $location->id, 'SN-LEGACY-KEEP', 'aa:bb:cc:dd:ee:32'),
            ],
        ])->assertCreated();
        $asset = Asset::query()->where('serial_number', 'SN-LEGACY')->firstOrFail();
        $this->putJson('/api/v1/po-assets/'.$stockPo['id'].'/usage', [
            'rows' => [['asset_id' => $asset->id, 'usage_status' => 'spare']],
        ])->assertOk();

        $originProject = $asset->fresh()->project_id;
        $originCustomer = $asset->fresh()->customer_id;

        $this->postJson('/api/v1/po-assets/'.$newPo['id'].'/receipts', [
            'customer_po_item_id' => $newItem,
            'received_qty' => 1,
        ])->assertCreated();
        $this->postJson('/api/v1/po-assets/'.$newPo['id'].'/spares', [
            'customer_po_item_id' => $newItem,
            'asset_ids' => [$asset->id],
            'location_id' => $location->id,
        ])->assertOk();

        PoSpareBinding::query()->where('asset_id', $asset->id)->update(['origin_location_id' => null]);

        $this->deleteJson('/api/v1/po-assets/'.$newPo['id'].'/spares/'.$asset->id)->assertOk();
        $released = $asset->fresh();
        $this->assertSame('spare', $released->usage_status);
        $this->assertSame('nst', $released->ownership);
        $this->assertSame($originProject, $released->project_id);
        $this->assertSame($originCustomer, $released->customer_id);
        $this->assertEquals(1, $this->getJson('/api/v1/po-assets/'.$newPo['id'].'/reconciliation')->json('data.summary.missing_qty'));
        $this->assertEquals(0, $this->getJson('/api/v1/po-assets/'.$newPo['id'].'/reconciliation')->json('data.summary.bound_spare_qty'));
        $this->assertNull(PoSpareBinding::query()->where('asset_id', $asset->id)->first());
    }

    /**
     * @return array{0: array<string, mixed>, 1: int}
     */
    private function order(string $poNumber, string $projectName, ProductType $product, int $qty): array
    {
        $customer = Customer::query()->first() ?? Customer::query()->create(['name' => 'CPWD', 'code' => 'CPWD', 'status' => 'active']);
        $endCustomer = EndCustomer::query()->first() ?? EndCustomer::query()->create(['name' => 'Site', 'code' => 'SITE', 'status' => 'active']);
        $project = Project::query()->create(['name' => $projectName, 'code' => strtoupper(substr($projectName, 0, 3)), 'status' => 'active']);

        $po = $this->postJson('/api/v1/customer-pos', [
            'purchase_order_number' => $poNumber,
            'purchase_order_date' => '2026-12-22',
            'customer_id' => $customer->id,
            'end_customer_id' => $endCustomer->id,
            'project_id' => $project->id,
            'items' => [[
                'product_type_id' => $product->id,
                'active_passive' => 'active',
                'qty' => $qty,
                'unit_price' => 100,
            ]],
        ])->assertCreated()->json('data');

        return [$po, $po['items'][0]['id']];
    }

    /**
     * @return array<string, mixed>
     */
    private function unit(int $item, int $index, int $locationId, string $serial, string $mac): array
    {
        return [
            'customer_po_item_id' => $item,
            'unit_index' => $index,
            'location_id' => $locationId,
            'serial_number' => $serial,
            'mac_address' => $mac,
            'warranty_start' => '2026-01-01',
            'warranty_end' => '2027-01-01',
        ];
    }

    private function productType(): ProductType
    {
        $category = Category::query()->create(['name' => 'Network', 'status' => 'active']);
        $subcategory = $category->subcategories()->create(['name' => 'AP', 'status' => 'active']);
        $manufacturer = Manufacturer::query()->create(['name' => 'Cisco', 'status' => 'active']);
        $model = $manufacturer->equipmentModels()->create(['name' => 'CW9176', 'status' => 'active']);

        return ProductType::query()->create([
            'product_number' => 'PRD-000902',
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
