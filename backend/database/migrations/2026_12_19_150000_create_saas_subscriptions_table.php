<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('saas_subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('subscription_id')->unique();
            $table->foreignId('product_type_id')->constrained('product_types')->restrictOnDelete();
            $table->foreignId('project_id')->constrained('projects')->restrictOnDelete();
            $table->foreignId('category_id')->constrained('categories')->restrictOnDelete();
            $table->foreignId('location_id')->constrained('locations')->restrictOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained('customers')->nullOnDelete();
            $table->foreignId('contract_id')->nullable()->constrained('contracts')->nullOnDelete();
            $table->string('contract_number')->nullable();
            $table->date('license_start_date')->nullable();
            $table->date('license_end_date')->nullable();
            $table->date('purchase_date')->nullable();
            $table->date('installation_date')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['project_id', 'location_id']);
        });

        $actions = ['view', 'create', 'edit', 'delete', 'export', 'manage'];
        $permissionIds = [];
        foreach ($actions as $action) {
            $permissionIds[$action] = DB::table('permissions')->insertGetId([
                'module' => 'saas',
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
            'technician' => ['view', 'create', 'edit'],
            'viewer' => ['view'],
        ];

        foreach ($grants as $slug => $roleActions) {
            if (! isset($roleIds[$slug])) {
                continue;
            }
            foreach ($roleActions as $action) {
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
        $permissionIds = DB::table('permissions')->where('module', 'saas')->pluck('id');
        DB::table('role_permissions')->whereIn('permission_id', $permissionIds)->delete();
        DB::table('permissions')->where('module', 'saas')->delete();
        Schema::dropIfExists('saas_subscriptions');
    }
};
