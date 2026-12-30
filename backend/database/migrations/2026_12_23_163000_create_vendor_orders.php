<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vendor_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('order_number')->unique();
            $table->foreignId('customer_po_id')->constrained('customer_pos')->restrictOnDelete();
            $table->string('vendor_name');
            $table->string('vendor_order_number')->nullable();
            $table->date('order_date');
            $table->timestamps();
            $table->softDeletes();

            $table->index(['customer_po_id', 'order_date']);
        });

        Schema::create('vendor_order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vendor_order_id')->constrained('vendor_orders')->cascadeOnDelete();
            $table->foreignId('customer_po_item_id')->constrained('customer_po_items')->restrictOnDelete();
            $table->decimal('ordered_qty', 12, 2)->default(0);
            $table->decimal('received_qty', 12, 2)->default(0);
            $table->timestamps();

            $table->unique(['vendor_order_id', 'customer_po_item_id']);
        });

        $actions = ['view', 'create', 'edit', 'delete', 'export', 'manage'];
        $permissionIds = [];
        foreach ($actions as $action) {
            $existing = DB::table('permissions')->where('module', 'vendor-orders')->where('action', $action)->value('id');
            $permissionIds[$action] = $existing ?: DB::table('permissions')->insertGetId([
                'module' => 'vendor-orders',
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
        Schema::dropIfExists('vendor_order_items');
        Schema::dropIfExists('vendor_orders');

        $permissionIds = DB::table('permissions')->where('module', 'vendor-orders')->pluck('id');
        DB::table('role_permissions')->whereIn('permission_id', $permissionIds)->delete();
        DB::table('permissions')->where('module', 'vendor-orders')->delete();
    }
};
