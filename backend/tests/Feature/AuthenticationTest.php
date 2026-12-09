<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleAndPermissionSeeder::class);
    }

    public function test_user_can_sign_in_and_read_their_profile(): void
    {
        $user = $this->userWithRole('viewer');

        $this->postJson('/api/v1/auth/login', [
            'email' => $user->email,
            'password' => 'password',
        ])->assertOk()
            ->assertJsonPath('data.email', $user->email)
            ->assertJsonPath('data.is_super_admin', false);

        $this->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.email', $user->email);
    }

    public function test_invalid_credentials_are_rejected(): void
    {
        $user = $this->userWithRole('viewer');

        $this->postJson('/api/v1/auth/login', [
            'email' => $user->email,
            'password' => 'wrong-password',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['email']);
    }

    public function test_inactive_user_cannot_sign_in(): void
    {
        $user = $this->userWithRole('viewer');
        $user->forceFill(['is_active' => false])->save();

        $this->postJson('/api/v1/auth/login', [
            'email' => $user->email,
            'password' => 'password',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['email']);
    }

    public function test_guest_cannot_open_the_dashboard(): void
    {
        $this->getJson('/api/v1/dashboard')->assertUnauthorized();
    }

    public function test_viewer_can_read_live_dashboard_counts_but_not_users(): void
    {
        $viewer = $this->userWithRole('viewer');
        $this->signIn($viewer);

        $this->getJson('/api/v1/dashboard')
            ->assertOk()
            ->assertJsonPath('total', 0)
            ->assertJsonPath('statuses', [])
            ->assertJsonPath('recent', [])
            ->assertJsonPath('expiry', [])
            ->assertJsonMissingPath('projects');

        $this->getJson('/api/v1/dashboard/expiry')
            ->assertOk()
            ->assertJsonPath('data', [])
            ->assertJsonPath('summary.expired', 0);

        $this->getJson('/api/v1/dashboard/search?q=ab')
            ->assertOk()
            ->assertJsonPath('data.total', 0)
            ->assertJsonPath('data.groups', []);

        $this->getJson('/api/v1/users')->assertForbidden();
    }

    public function test_admin_can_create_a_user_and_cannot_remove_the_last_super_admin(): void
    {
        $admin = $this->userWithRole('admin');
        $super = $this->userWithRole('super-admin');
        $viewerRole = Role::query()->where('slug', 'viewer')->firstOrFail();

        $this->signIn($admin);

        $this->postJson('/api/v1/users', [
            'name' => 'Floor Technician',
            'email' => 'tech@nst.local',
            'password' => 'password1',
            'password_confirmation' => 'password1',
            'access_scope' => 'global',
            'role_ids' => [$viewerRole->id],
        ])->assertCreated()
            ->assertJsonPath('data.email', 'tech@nst.local');

        $this->deleteJson('/api/v1/users/'.$super->id)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['role_ids']);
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
