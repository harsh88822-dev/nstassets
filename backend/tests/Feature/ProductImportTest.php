<?php

namespace Tests\Feature;

use App\Models\ProductType;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\ReferenceDataSeeder;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class ProductImportTest extends TestCase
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

    public function test_products_can_be_imported_from_csv(): void
    {
        $this->signIn($this->userWithRole('admin'));

        $csv = implode("\n", [
            'category,subcategory,brand,model,status',
            'Network,Switches,Cisco,C9300-IMPORT,active',
            'Network,Switches,Cisco,C9300-IMPORT,active',
        ])."\n";

        $file = UploadedFile::fake()->createWithContent('products.csv', $csv);

        $this->post('/api/v1/product-types/import', ['file' => $file], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('data.success_rows', 1)
            ->assertJsonPath('data.error_rows', 1);

        $this->assertSame(1, ProductType::query()->whereHas('equipmentModel', fn ($query) => $query->where('name', 'C9300-IMPORT'))->count());
    }

    private function userWithRole(string $slug): User
    {
        $user = User::factory()->create();
        $role = Role::query()->where('slug', $slug)->firstOrFail();
        $user->roles()->attach($role->id);

        return $user;
    }

    private function signIn(User $user): void
    {
        $this->postJson('/api/v1/auth/login', [
            'email' => $user->email,
            'password' => 'password',
        ])->assertOk();
    }
}
