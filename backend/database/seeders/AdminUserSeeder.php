<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;

class AdminUserSeeder extends Seeder
{
    public function run(): void
    {
        $password = env('SEED_ADMIN_PASSWORD');

        if (! is_string($password) || $password === '') {
            if (! app()->environment('local')) {
                return;
            }

            $password = 'password';
        }

        $email = env('SEED_ADMIN_EMAIL', 'admin@nstassets.com');

        $user = User::query()->updateOrCreate(
            ['email' => $email],
            [
                'name' => 'NST Administrator',
                'password' => $password,
                'access_scope' => 'global',
                'is_active' => true,
                'email_verified_at' => now(),
            ],
        );

        $role = Role::query()->where('slug', 'super-admin')->firstOrFail();
        $user->roles()->syncWithoutDetaching([$role->id]);
    }
}
