<?php

namespace Tests\Feature;

use App\Models\Asset;
use App\Models\AssetStatus;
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

class AssetRegistrationTest extends TestCase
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

    public function test_a_unit_receives_an_asset_id_copied_from_its_product_type(): void
    {
        $admin = $this->userWithRole('admin');
        $this->signIn($admin);
        $product = $this->productType();
        $location = Location::query()->create(['type' => 'country', 'name' => 'India', 'status' => 'active']);
        $project = $this->project();
        $status = AssetStatus::query()->where('slug', 'in_stock')->firstOrFail();
        $year = now()->year;

        $created = $this->postJson('/api/v1/assets', [
            'product_type_id' => $product->id,
            'location_id' => $location->id,
            'project_id' => $project->id,
            'asset_status_id' => $status->id,
            'active_passive' => 'active',
            'serial_number' => 'SN-1',
            'mac_address' => 'aa:bb:cc:dd:ee:01',
            'warranty_start' => '2026-01-01',
            'warranty_end' => '2027-01-01',
            'quantity' => 1,
        ])->assertCreated()->json('data.0');

        $this->assertSame("AST-{$year}-000001", $created['asset_code']);
        $this->assertSame("QR-AST-{$year}-000001", $created['qr_reference']);
        $this->assertSame($product->product_number, $created['product_number']);
        $this->assertSame($product->category_id, $created['category']['id']);
        $this->assertSame('SN-1', $created['serial_number']);

        $this->postJson('/api/v1/assets', [
            'product_type_id' => $product->id,
            'location_id' => $location->id,
            'project_id' => $project->id,
            'asset_status_id' => $status->id,
            'active_passive' => 'passive',
            'quantity' => 2,
        ])->assertCreated()->assertJsonPath('data.1.asset_code', "AST-{$year}-000003");

        $this->deleteJson('/api/v1/assets/'.$created['id'])->assertOk();

        $next = $this->postJson('/api/v1/assets', [
            'product_type_id' => $product->id,
            'location_id' => $location->id,
            'project_id' => $project->id,
            'asset_status_id' => $status->id,
            'active_passive' => 'active',
            'serial_number' => 'SN-4',
            'mac_address' => 'aa:bb:cc:dd:ee:04',
            'warranty_start' => '2026-01-01',
            'warranty_end' => '2027-01-01',
        ])->assertCreated()->json('data.0.asset_code');

        $this->assertSame("AST-{$year}-000004", $next);
        $this->assertSame(5, IdentifierSequence::query()->where('sequence_key', 'asset-'.$year)->value('next_number'));
    }

    public function test_a_reserved_asset_id_is_kept_when_the_unit_is_saved(): void
    {
        $admin = $this->userWithRole('admin');
        $this->signIn($admin);
        $year = now()->year;

        $reserved = $this->postJson('/api/v1/assets/reserve')->assertCreated()->json('data');

        $this->assertSame("AST-{$year}-000001", $reserved['asset_code']);
        $this->assertSame("QR-AST-{$year}-000001", $reserved['qr_reference']);

        $saved = $this->postJson('/api/v1/assets', [
            ...$this->unitPayload(),
            'serial_number' => 'SN-RESERVED',
            'asset_code' => $reserved['asset_code'],
        ])->assertCreated()->json('data.0');

        $this->assertSame($reserved['asset_code'], $saved['asset_code']);
        $this->assertSame($reserved['qr_reference'], $saved['qr_reference']);
        $this->getJson('/api/v1/assets/by-code/'.$saved['asset_code'])->assertOk()->assertJsonPath('data.id', $saved['id']);

        $this->postJson('/api/v1/assets', [
            ...$this->unitPayload(),
            'serial_number' => 'SN-NEXT',
            'asset_code' => $reserved['asset_code'],
        ])->assertUnprocessable()->assertJsonValidationErrors(['asset_code']);
    }

    public function test_a_single_unit_requires_a_serial_and_a_repeat_serial_is_rejected(): void
    {
        $admin = $this->userWithRole('admin');
        $this->signIn($admin);
        $payload = $this->unitPayload();

        $this->postJson('/api/v1/assets', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['serial_number']);
        $this->postJson('/api/v1/assets', [...$payload, 'quantity' => 2])->assertCreated();
        $this->postJson('/api/v1/assets', [...$payload, 'serial_number' => 'SN-9'])->assertCreated();
        $this->postJson('/api/v1/assets', [...$payload, 'serial_number' => 'SN-9'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['serial_number']);
    }

    public function test_active_units_require_serial_and_can_omit_mac_and_warranty_dates(): void
    {
        $admin = $this->userWithRole('admin');
        $this->signIn($admin);
        $payload = $this->unitPayload();
        unset($payload['mac_address'], $payload['warranty_start'], $payload['warranty_end']);

        $this->postJson('/api/v1/assets', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['serial_number']);

        $created = $this->postJson('/api/v1/assets', [
            ...$payload,
            'serial_number' => 'SN-ACTIVE-1',
        ])->assertCreated()->json('data.0');

        $this->assertSame('active', $created['active_passive']);
        $this->assertNull($created['mac_address']);
        $this->assertNull($created['warranty_start']);
        $this->assertNull($created['warranty_end']);
    }

    public function test_passive_units_can_omit_serial_mac_and_warranty_dates(): void
    {
        $admin = $this->userWithRole('admin');
        $this->signIn($admin);
        $payload = $this->unitPayload();
        unset($payload['mac_address'], $payload['warranty_start'], $payload['warranty_end']);

        $created = $this->postJson('/api/v1/assets', [
            ...$payload,
            'active_passive' => 'passive',
        ])->assertCreated()->json('data.0');

        $this->assertSame('passive', $created['active_passive']);
        $this->assertNull($created['serial_number']);
        $this->assertNull($created['mac_address']);
        $this->assertNull($created['warranty_start']);
        $this->assertNull($created['warranty_end']);
    }

    public function test_viewer_cannot_add_a_unit(): void
    {
        $viewer = $this->userWithRole('viewer');
        $this->signIn($viewer);
        $payload = $this->unitPayload();

        $this->postJson('/api/v1/assets', $payload)->assertForbidden();
    }

    public function test_location_scope_hides_assets_outside_the_assigned_site(): void
    {
        $product = $this->productType();
        $india = Location::query()->create(['type' => 'country', 'name' => 'India', 'status' => 'active']);
        $uae = Location::query()->create(['type' => 'country', 'name' => 'UAE', 'status' => 'active']);
        $project = $this->project();
        $status = AssetStatus::query()->where('slug', 'in_stock')->firstOrFail();
        $hidden = Asset::query()->create([
            'asset_code' => 'AST-2026-000099',
            'qr_reference' => 'QR-AST-2026-000099',
            'product_type_id' => $product->id,
            'category_id' => $product->category_id,
            'subcategory_id' => $product->subcategory_id,
            'manufacturer_id' => $product->manufacturer_id,
            'model_id' => $product->model_id,
            'location_id' => $uae->id,
            'asset_status_id' => $status->id,
        ]);

        $technician = $this->userWithRole('technician');
        $technician->forceFill(['access_scope' => 'location'])->save();
        $technician->locations()->attach($india->id);
        $this->signIn($technician);

        $this->getJson('/api/v1/assets')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/assets/'.$hidden->id)->assertNotFound();
        $this->postJson('/api/v1/assets', [
            'product_type_id' => $product->id,
            'location_id' => $uae->id,
            'project_id' => $project->id,
            'asset_status_id' => $status->id,
            'active_passive' => 'passive',
            'serial_number' => 'SN-UAE',
        ])->assertUnprocessable()->assertJsonValidationErrors(['location_id']);

        $this->postJson('/api/v1/assets', [
            'product_type_id' => $product->id,
            'location_id' => $india->id,
            'project_id' => $project->id,
            'asset_status_id' => $status->id,
            'active_passive' => 'passive',
            'serial_number' => 'SN-INDIA',
        ])->assertCreated();
        $this->getJson('/api/v1/assets')->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_optional_network_fields_and_dates_round_trip(): void
    {
        $admin = $this->userWithRole('admin');
        $this->signIn($admin);
        $payload = $this->unitPayload();

        $this->postJson('/api/v1/assets', [
            ...$payload,
            'serial_number' => 'SN-NET',
            'assigned_to' => $admin->id,
            'ip_address' => '2001:db8::1',
            'mac_address' => 'aa:bb:cc:dd:ee:ff',
            'hostname' => 'core-sw-1',
            'purchase_date' => '2026-01-01',
            'installation_date' => '2026-01-15',
            'warranty_start' => '2026-01-01',
            'warranty_end' => '2027-01-01',
            'remarks' => 'Rack A',
        ])->assertCreated()
            ->assertJsonPath('data.0.serial_number', 'SN-NET')
            ->assertJsonPath('data.0.ip_address', '2001:db8::1')
            ->assertJsonPath('data.0.mac_address', 'aa:bb:cc:dd:ee:ff')
            ->assertJsonPath('data.0.hostname', 'core-sw-1')
            ->assertJsonPath('data.0.installation_date', '2026-01-15')
            ->assertJsonPath('data.0.assignee.id', $admin->id)
            ->assertJsonPath('data.0.remarks', 'Rack A');

        $this->postJson('/api/v1/assets', [
            ...$payload,
            'serial_number' => 'SN-BAD',
            'mac_address' => 'not-a-mac',
        ])->assertUnprocessable()->assertJsonValidationErrors(['mac_address']);

        $this->postJson('/api/v1/assets', [
            ...$payload,
            'serial_number' => 'SN-DATE',
            'purchase_date' => '2026-02-01',
            'installation_date' => '2026-01-01',
        ])->assertUnprocessable()->assertJsonValidationErrors(['installation_date']);

        $this->postJson('/api/v1/assets', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['serial_number']);
    }

    public function test_the_same_ip_is_rejected_for_the_same_project_device_and_location(): void
    {
        $admin = $this->userWithRole('admin');
        $this->signIn($admin);
        $payload = $this->unitPayload();

        $this->postJson('/api/v1/assets', [
            ...$payload,
            'serial_number' => 'SN-IP-1',
            'ip_address' => '10.10.10.10',
        ])->assertCreated();

        $this->postJson('/api/v1/assets', [
            ...$payload,
            'serial_number' => 'SN-IP-2',
            'ip_address' => '10.10.10.10',
        ])->assertUnprocessable()->assertJsonValidationErrors(['ip_address']);

        $otherLocation = Location::query()->create(['type' => 'country', 'name' => 'UAE '.uniqid(), 'status' => 'active']);
        $this->postJson('/api/v1/assets', [
            ...$payload,
            'location_id' => $otherLocation->id,
            'serial_number' => 'SN-IP-3',
            'ip_address' => '10.10.10.10',
        ])->assertCreated();

        $otherProject = $this->project();
        $this->postJson('/api/v1/assets', [
            ...$payload,
            'project_id' => $otherProject->id,
            'serial_number' => 'SN-IP-4',
            'ip_address' => '10.10.10.10',
        ])->assertCreated();
    }

    public function test_contract_number_links_an_existing_contract(): void
    {
        $this->signIn($this->userWithRole('admin'));
        $customer = Customer::query()->create(['name' => 'Acme '.uniqid(), 'code' => 'C'.random_int(1000, 9999), 'status' => 'active']);
        $endCustomer = EndCustomer::query()->create(['name' => 'Site Acme '.uniqid(), 'code' => 'E'.random_int(1000, 9999), 'status' => 'active']);
        Contract::query()->create([
            'contract_number' => 'CNT-MANUAL-1',
            'customer_id' => $customer->id,
            'status' => 'active',
        ]);
        $payload = [
            ...$this->unitPayload(),
            'serial_number' => 'SN-CNT-1',
            'customer_id' => $endCustomer->id,
            'contract_number' => 'CNT-MANUAL-1',
        ];

        $created = $this->postJson('/api/v1/assets', $payload)
            ->assertCreated()
            ->json('data.0');

        $this->assertSame('CNT-MANUAL-1', $created['contract']['name']);
        $this->assertSame($endCustomer->id, $created['customer']['id']);

        $this->postJson('/api/v1/assets', [
            ...$this->unitPayload(),
            'serial_number' => 'SN-CNT-2',
            'customer_id' => $endCustomer->id,
            'contract_number' => 'CNT-MANUAL-2',
        ])->assertUnprocessable()->assertJsonValidationErrors(['contract_number']);
    }

    /**
     * @return array<string, int>
     */
    private function unitPayload(): array
    {
        $product = $this->productType();
        $location = Location::query()->create(['type' => 'country', 'name' => 'India '.uniqid(), 'status' => 'active']);

        return [
            'product_type_id' => $product->id,
            'active_passive' => 'active',
            'location_id' => $location->id,
            'project_id' => $this->project()->id,
            'asset_status_id' => AssetStatus::query()->where('slug', 'in_stock')->value('id'),
            'mac_address' => 'aa:bb:cc:dd:ee:ff',
            'warranty_start' => '2026-01-01',
            'warranty_end' => '2027-01-01',
        ];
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
