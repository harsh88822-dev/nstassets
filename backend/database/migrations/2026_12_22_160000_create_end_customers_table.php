<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('end_customers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('name');
            $table->string('code')->unique();
            $table->string('contact_person')->nullable();
            $table->string('email')->nullable();
            $table->string('phone', 40)->nullable();
            $table->text('address')->nullable();
            $table->string('city')->nullable();
            $table->string('country')->nullable();
            $table->string('status', 32)->default('active');
            $table->timestamps();
            $table->softDeletes();
        });

        foreach (DB::table('customers')->orderBy('id')->get() as $customer) {
            DB::table('end_customers')->insert([
                'id' => $customer->id,
                'created_by' => $customer->created_by ?? null,
                'updated_by' => $customer->updated_by ?? null,
                'name' => $customer->name,
                'code' => $customer->code,
                'contact_person' => $customer->contact_person,
                'email' => $customer->email,
                'phone' => $customer->phone,
                'address' => $customer->address,
                'city' => $customer->city,
                'country' => $customer->country,
                'status' => $customer->status,
                'created_at' => $customer->created_at,
                'updated_at' => $customer->updated_at,
                'deleted_at' => $customer->deleted_at,
            ]);
        }

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("
                SELECT setval(
                    pg_get_serial_sequence('end_customers', 'id'),
                    COALESCE((SELECT MAX(id) FROM end_customers), 1),
                    EXISTS (SELECT 1 FROM end_customers)
                )
            ");
        }

        Schema::table('assets', function (Blueprint $table) {
            $table->dropForeign(['customer_id']);
            $table->foreign('customer_id')->references('id')->on('end_customers')->nullOnDelete();
        });

        Schema::table('saas_subscriptions', function (Blueprint $table) {
            $table->dropForeign(['customer_id']);
            $table->foreign('customer_id')->references('id')->on('end_customers')->nullOnDelete();
        });

        $actions = ['view', 'create', 'edit', 'delete', 'export', 'manage'];
        $permissionIds = [];
        foreach ($actions as $action) {
            $existing = DB::table('permissions')->where('module', 'end-customers')->where('action', $action)->value('id');
            $permissionIds[$action] = $existing ?: DB::table('permissions')->insertGetId([
                'module' => 'end-customers',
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
        Schema::table('assets', function (Blueprint $table) {
            $table->dropForeign(['customer_id']);
            $table->foreign('customer_id')->references('id')->on('customers')->nullOnDelete();
        });

        Schema::table('saas_subscriptions', function (Blueprint $table) {
            $table->dropForeign(['customer_id']);
            $table->foreign('customer_id')->references('id')->on('customers')->nullOnDelete();
        });

        $permissionIds = DB::table('permissions')->where('module', 'end-customers')->pluck('id');
        DB::table('role_permissions')->whereIn('permission_id', $permissionIds)->delete();
        DB::table('permissions')->where('module', 'end-customers')->delete();
        Schema::dropIfExists('end_customers');
    }
};
