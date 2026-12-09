<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ActivityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);
    }

    public function test_activity_lists_who_created_a_project(): void
    {
        $admin = $this->userWithRole('admin');
        $this->signIn($admin);

        $project = $this->postJson('/api/v1/projects', [
            'name' => 'Alpha Site',
            'code' => 'A1',
            'status' => 'active',
        ])->assertCreated()->json('data');

        $this->assertSame($admin->name, $project['creator']['name']);

        $this->getJson('/api/v1/activity?module=projects')
            ->assertOk()
            ->assertJsonFragment([
                'action' => 'created',
                'module' => 'projects',
            ])
            ->assertJsonPath('data.0.user.name', $admin->name);
    }

    public function test_activity_requires_permission(): void
    {
        $this->signIn($this->userWithRole('technician'));
        $this->getJson('/api/v1/activity')->assertForbidden();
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
