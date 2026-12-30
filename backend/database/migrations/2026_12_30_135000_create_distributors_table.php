<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('distributors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('name');
            $table->string('code')->unique();
            $table->string('contact_person')->nullable();
            $table->string('email')->nullable();
            $table->string('phone', 40)->nullable();
            $table->text('billing_address')->nullable();
            $table->string('billing_state')->nullable();
            $table->string('billing_city')->nullable();
            $table->string('status', 32)->default('active');
            $table->timestamps();
            $table->softDeletes();
        });

        $actions = ['view', 'create', 'edit', 'delete', 'export', 'manage'];
        $permissionIds = [];
        foreach ($actions as $action) {
            $existing = DB::table('permissions')->where('module', 'distributors')->where('action', $action)->value('id');
            $permissionIds[$action] = $existing ?: DB::table('permissions')->insertGetId([
                'module' => 'distributors',
                'action' => $action,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $roleIds = DB::table('roles')->pluck('id', 'slug');
        $grants = [
            'super-admin' => $actions,
            'admin' => $actions,
            'manager' => ['view', 'export'],
            'technician' => ['view'],
            'viewer' => ['view'],
        ];

        foreach ($grants as $slug => $roleActions) {
            if (! isset($roleIds[$slug])) {
                continue;
            }
            foreach ($roleActions as $action) {
                $already = DB::table('role_permissions')
                    ->where('role_id', $roleIds[$slug])
                    ->where('permission_id', $permissionIds[$action])
                    ->exists();
                if ($already) {
                    continue;
                }
                DB::table('role_permissions')->insert([
                    'permission_id' => $permissionIds[$action],
                    'role_id' => $roleIds[$slug],
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        $permissionIds = DB::table('permissions')->where('module', 'distributors')->pluck('id');
        DB::table('role_permissions')->whereIn('permission_id', $permissionIds)->delete();
        DB::table('permissions')->where('module', 'distributors')->delete();
        Schema::dropIfExists('distributors');
    }
};
