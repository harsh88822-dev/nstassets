<?php

namespace Tests\Feature;

use App\Models\Asset;
use App\Models\Category;
use App\Models\CustomerPo;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\ReferenceDataSeeder;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NavCountTest extends TestCase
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

    public function test_guest_cannot_read_menu_counts(): void
    {
        $this->getJson('/api/v1/nav-counts')->assertUnauthorized();
    }

    public function test_menu_counts_match_visible_records_and_hide_forbidden_modules(): void
    {
        $admin = $this->userWithRole('admin');
        $this->signIn($admin);

        $category = Category::query()->create([
            'name' => 'Network',
            'status' => 'active',
        ]);
        $deleted = Category::query()->create([
            'name' => 'Retired',
            'status' => 'inactive',
        ]);
        $deleted->delete();

        $this->getJson('/api/v1/nav-counts')
            ->assertOk()
            ->assertJsonPath('data.categories', Category::query()->count())
            ->assertJsonPath('data.assets', Asset::query()->count())
            ->assertJsonPath('data.customer-pos', CustomerPo::query()->count())
            ->assertJsonPath('data.incoming-assets', CustomerPo::query()->count())
            ->assertJsonPath('data.users', User::query()->count())
            ->assertJsonMissingPath('data.reports');

        $this->assertSame($category->id, Category::query()->where('name', 'Network')->value('id'));
    }

    public function test_viewer_menu_counts_omit_modules_they_cannot_open(): void
    {
        $viewer = $this->userWithRole('viewer');
        $this->signIn($viewer);

        $response = $this->getJson('/api/v1/nav-counts')->assertOk();
        $this->assertSame(0, $response->json('data.assets'));
        $this->assertArrayNotHasKey('users', $response->json('data'));
        $this->assertArrayNotHasKey('incoming-assets', $response->json('data'));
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
