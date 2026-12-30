<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Customer;
use App\Models\CustomerPo;
use App\Models\EndCustomer;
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

class CustomerPoImportTest extends TestCase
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

    public function test_template_downloads_as_excel(): void
    {
        $this->signIn($this->userWithRole('admin'));

        $content = $this->get('/api/v1/customer-pos/import/template')
            ->assertOk()
            ->streamedContent();

        $this->assertStringStartsWith('PK', $content);

        $path = tempnam(sys_get_temp_dir(), 'cpo').'.xlsx';
        file_put_contents($path, $content);
        $rows = XlsxWorkbook::read($path, 'Customer PO');
        @unlink($path);

        $this->assertSame('PO number', $rows[0]['values'][0]);
        $this->assertSame('Project', $rows[0]['values'][12]);
        $this->assertNotContains('Project code', $rows[0]['values']);
        $this->assertSame('Product', $rows[0]['values'][15]);
        $this->assertNotContains('Product HSN', $rows[0]['values']);
        $this->assertSame('Active or Passive', $rows[0]['values'][16]);
    }

    public function test_excel_rows_with_the_same_po_number_become_one_customer_po(): void
    {
        $this->signIn($this->userWithRole('admin'));
        $catalog = $this->catalog();

        $file = $this->sheet([
            $this->line($catalog, 'PO-XLS-1', 'Switch 0', 'Active', '2', '100'),
            $this->line($catalog, 'PO-XLS-1', 'Switch 1', 'Passive', '1', '50'),
            $this->line($catalog, 'PO-XLS-2', 'Switch 0', 'Active', '1', '25'),
        ]);

        $this->post('/api/v1/customer-pos/import', ['file' => $file], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('data.imported_pos', 2)
            ->assertJsonPath('data.success_rows', 3)
            ->assertJsonPath('data.error_rows', 0);

        $first = CustomerPo::query()->where('purchase_order_number', 'PO-XLS-1')->firstOrFail();
        $this->assertSame('2026-12-23', $first->purchase_order_date?->format('Y-m-d'));
        $this->assertSame('Riya', $first->customer_contact_person);
        $this->assertCount(2, $first->items);
        $this->assertEquals(250, (float) $first->total_price);
        $this->assertSame('passive', $first->items[1]->active_passive);

        $this->assertDatabaseHas('customer_pos', ['purchase_order_number' => 'PO-XLS-2']);
    }

    public function test_a_product_number_or_model_can_identify_the_product(): void
    {
        $this->signIn($this->userWithRole('admin'));
        $catalog = $this->catalog();

        $file = $this->sheet([
            $this->line($catalog, 'PO-XLS-PN', 'PRD-IMP-0', 'Active', '1', '40'),
        ]);

        $this->post('/api/v1/customer-pos/import', ['file' => $file], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('data.imported_pos', 1);

        $this->assertDatabaseHas('customer_pos', ['purchase_order_number' => 'PO-XLS-PN']);

        $modelFile = $this->sheet([
            $this->line($catalog, 'PO-XLS-MODEL', 'C9500', 'Passive', '1', '40'),
        ]);

        $this->post('/api/v1/customer-pos/import', ['file' => $modelFile], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('data.imported_pos', 1);

        $this->assertDatabaseHas('customer_pos', ['purchase_order_number' => 'PO-XLS-MODEL']);
    }

    public function test_a_bad_row_does_not_block_another_customer_po(): void
    {
        $this->signIn($this->userWithRole('admin'));
        $catalog = $this->catalog();
        $bad = $this->line($catalog, 'PO-BAD', 'Switch 0', 'Active', '1', '10');
        $bad[15] = 'Unknown product';

        $file = $this->sheet([
            $this->line($catalog, 'PO-GOOD', 'Switch 0', 'Active', '1', '10'),
            $bad,
        ]);

        $this->post('/api/v1/customer-pos/import', ['file' => $file], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('data.imported_pos', 1)
            ->assertJsonPath('data.error_rows', 1);

        $this->assertDatabaseHas('customer_pos', ['purchase_order_number' => 'PO-GOOD']);
        $this->assertDatabaseMissing('customer_pos', ['purchase_order_number' => 'PO-BAD']);
    }

    public function test_viewer_cannot_download_or_upload_customer_po_excel(): void
    {
        $this->signIn($this->userWithRole('viewer'));

        $this->get('/api/v1/customer-pos/import/template')->assertForbidden();
        $this->post('/api/v1/customer-pos/import', [], ['Accept' => 'application/json'])->assertForbidden();
    }

    /**
     * @param  list<list<string>>  $lines
     */
    private function sheet(array $lines): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'cpo').'.xlsx';
        XlsxWorkbook::write($path, [[
            'name' => 'Customer PO',
            'rows' => [
                [
                    'PO number',
                    'Purchase order date',
                    'Tender No',
                    'Tender description',
                    'Customer code',
                    'Customer contact person',
                    'Customer email',
                    'Customer phone',
                    'End customer code',
                    'End customer contact person',
                    'End customer email',
                    'End customer phone',
                    'Project',
                    'Category',
                    'Sub category',
                    'Product',
                    'Active or Passive',
                    'Description',
                    'Qty',
                    'Unit price',
                ],
                ...$lines,
            ],
        ]]);

        return new UploadedFile($path, 'customer-pos.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    }

    /**
     * @param  array{category: string, subcategory: string, customer: string, end_customer: string, project: string}  $catalog
     * @return list<string>
     */
    private function line(array $catalog, string $po, string $product, string $activePassive, string $qty, string $price): array
    {
        return [
            $po,
            '23/12/2026',
            'TND-1',
            'Imported tender',
            $catalog['customer'],
            '',
            '',
            '',
            $catalog['end_customer'],
            '',
            '',
            '',
            $catalog['project'],
            $catalog['category'],
            $catalog['subcategory'],
            $product,
            $activePassive,
            'Imported line',
            $qty,
            $price,
        ];
    }

    /**
     * @return array{category: string, subcategory: string, customer: string, end_customer: string, project: string}
     */
    private function catalog(): array
    {
        $category = Category::query()->create(['name' => 'Network Import', 'status' => 'active']);
        $subcategory = $category->subcategories()->create(['name' => 'Switches', 'status' => 'active']);
        $manufacturer = Manufacturer::query()->create(['name' => 'Cisco Import', 'status' => 'active']);
        foreach (['C9300', 'C9500'] as $index => $modelName) {
            $model = $manufacturer->equipmentModels()->create(['name' => $modelName, 'status' => 'active']);
            ProductType::query()->create([
                'product_number' => 'PRD-IMP-'.$index,
                'name' => 'Switch '.$index,
                'category_id' => $category->id,
                'subcategory_id' => $subcategory->id,
                'manufacturer_id' => $manufacturer->id,
                'model_id' => $model->id,
                'status' => 'active',
            ]);
        }

        Customer::query()->create([
            'name' => 'Import Customer',
            'code' => 'IMPC',
            'contact_person' => 'Riya',
            'email' => 'riya@example.com',
            'status' => 'active',
        ]);
        EndCustomer::query()->create([
            'name' => 'Import Site',
            'code' => 'IMPE',
            'contact_person' => 'Amit',
            'status' => 'active',
        ]);
        Project::query()->create(['name' => 'Import Project', 'code' => 'IMPP', 'status' => 'active']);

        return [
            'category' => 'Network Import',
            'subcategory' => 'Switches',
            'customer' => 'IMPC',
            'end_customer' => 'IMPE',
            'project' => 'Import Project',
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
