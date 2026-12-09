<?php

namespace App\Services;

use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class UserService
{
    public function __construct(private readonly ActivityLogger $activity) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $actor): User
    {
        $this->assertCanAssignRoles($actor, $data['role_ids']);

        return DB::transaction(function () use ($data) {
            $user = User::query()->create([
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => $data['password'],
                'phone' => $data['phone'] ?? null,
                'access_scope' => $data['access_scope'],
                'is_active' => $data['is_active'] ?? true,
            ]);

            $user->roles()->sync($data['role_ids']);
            $this->syncAccess($user, $data);

            $user->load('roles');

            $this->activity->log('created', 'users', $user->id, null, $this->snapshot($user));

            return $user;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(User $user, array $data, User $actor): User
    {
        $nextRoles = array_key_exists('role_ids', $data)
            ? $data['role_ids']
            : $user->roles()->pluck('roles.id')->all();
        $nextActive = (bool) ($data['is_active'] ?? $user->is_active);

        if (array_key_exists('role_ids', $data)) {
            $this->assertCanAssignRoles($actor, $data['role_ids']);
        }

        $this->assertKeepsASuperAdmin($user, $nextRoles, $nextActive);

        return DB::transaction(function () use ($user, $data) {
            $before = $this->snapshot($user);

            $user->fill([
                'name' => $data['name'] ?? $user->name,
                'email' => $data['email'] ?? $user->email,
                'phone' => array_key_exists('phone', $data) ? $data['phone'] : $user->phone,
                'access_scope' => $data['access_scope'] ?? $user->access_scope,
                'is_active' => $data['is_active'] ?? $user->is_active,
            ]);

            if (! empty($data['password'])) {
                $user->password = $data['password'];
                $user->must_change_password = false;
            }

            $user->save();

            if (array_key_exists('role_ids', $data)) {
                $user->roles()->sync($data['role_ids']);
            }

            if (array_key_exists('location_ids', $data) || array_key_exists('project_ids', $data)) {
                $this->syncAccess($user, $data);
            }

            $user->load('roles');
            $this->activity->log('updated', 'users', $user->id, $before, $this->snapshot($user));

            return $user;
        });
    }

    public function delete(User $user, User $actor): void
    {
        if ($actor->is($user)) {
            throw ValidationException::withMessages([
                'user' => 'You cannot delete your own account.',
            ]);
        }

        $this->assertKeepsASuperAdmin($user, [], false);

        DB::transaction(function () use ($user) {
            $before = $this->snapshot($user);
            $user->delete();
            $this->activity->log('deleted', 'users', $user->id, $before, null);
        });
    }

    /**
     * @param  list<int>  $roleIds
     */
    private function assertCanAssignRoles(User $actor, array $roleIds): void
    {
        if ($actor->isSuperAdmin()) {
            return;
        }

        $assignsSuperAdmin = Role::query()
            ->whereIn('id', $roleIds)
            ->where('slug', 'super-admin')
            ->exists();

        if ($assignsSuperAdmin) {
            throw ValidationException::withMessages([
                'role_ids' => 'Only a super admin can assign the super admin role.',
            ]);
        }
    }

    /**
     * @param  list<int>  $roleIds
     */
    private function assertKeepsASuperAdmin(User $user, array $roleIds, bool $willBeActive): void
    {
        if (! $user->isSuperAdmin()) {
            return;
        }

        $stillSuperAdmin = $roleIds === []
            ? false
            : Role::query()->whereIn('id', $roleIds)->where('slug', 'super-admin')->exists();

        if ($stillSuperAdmin && $willBeActive) {
            return;
        }

        $others = User::query()
            ->whereKeyNot($user->id)
            ->where('is_active', true)
            ->whereHas('roles', fn ($query) => $query->where('slug', 'super-admin'))
            ->count();

        if ($others === 0) {
            throw ValidationException::withMessages([
                'role_ids' => 'The system must keep at least one active super admin.',
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function syncAccess(User $user, array $data): void
    {
        if (array_key_exists('location_ids', $data)) {
            $user->locations()->sync($data['location_ids'] ?? []);
        }

        if (array_key_exists('project_ids', $data)) {
            $user->projects()->sync($data['project_ids'] ?? []);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(User $user): array
    {
        $user->loadMissing('roles');

        return [
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->phone,
            'access_scope' => $user->access_scope,
            'is_active' => $user->is_active,
            'roles' => $user->roles->pluck('slug')->values()->all(),
        ];
    }
}
