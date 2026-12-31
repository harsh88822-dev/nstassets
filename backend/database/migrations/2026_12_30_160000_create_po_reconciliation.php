<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('assets', function (Blueprint $table) {
            $table->string('ownership', 20)->nullable()->after('customer_id');
            $table->index('ownership');
        });

        Schema::table('customer_pos', function (Blueprint $table) {
            $table->timestamp('reconciliation_confirmed_at')->nullable()->after('total_price');
            $table->foreignId('reconciliation_confirmed_by')->nullable()->after('reconciliation_confirmed_at')->constrained('users')->nullOnDelete();
        });

        Schema::create('po_receipt_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('customer_po_id')->constrained('customer_pos')->cascadeOnDelete();
            $table->foreignId('customer_po_item_id')->nullable()->constrained('customer_po_items')->nullOnDelete();
            $table->foreignId('product_type_id')->constrained('product_types')->restrictOnDelete();
            $table->foreignId('category_id')->constrained('categories')->restrictOnDelete();
            $table->foreignId('subcategory_id')->constrained('subcategories')->restrictOnDelete();
            $table->decimal('received_qty', 12, 2);
            $table->text('remarks')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['customer_po_id', 'customer_po_item_id']);
        });

        Schema::create('po_missing_closures', function (Blueprint $table) {
            $table->id();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('customer_po_id')->constrained('customer_pos')->cascadeOnDelete();
            $table->foreignId('customer_po_item_id')->constrained('customer_po_items')->cascadeOnDelete();
            $table->decimal('closed_qty', 12, 2);
            $table->text('remarks')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique('customer_po_item_id');
        });

        DB::table('assets')
            ->whereNotNull('customer_po_item_id')
            ->whereNull('ownership')
            ->update(['ownership' => 'customer']);

        $actions = ['view', 'create', 'edit', 'delete', 'export', 'manage'];
        $permissionIds = [];
        foreach ($actions as $action) {
            $existing = DB::table('permissions')->where('module', 'po-assets')->where('action', $action)->value('id');
            $permissionIds[$action] = $existing ?: DB::table('permissions')->insertGetId([
                'module' => 'po-assets',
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
            'technician' => ['view', 'create', 'edit', 'delete'],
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
        Schema::dropIfExists('po_missing_closures');
        Schema::dropIfExists('po_receipt_entries');

        Schema::table('customer_pos', function (Blueprint $table) {
            $table->dropConstrainedForeignId('reconciliation_confirmed_by');
            $table->dropColumn('reconciliation_confirmed_at');
        });

        Schema::table('assets', function (Blueprint $table) {
            $table->dropIndex(['ownership']);
            $table->dropColumn('ownership');
        });

        $permissionIds = DB::table('permissions')->where('module', 'po-assets')->pluck('id');
        DB::table('role_permissions')->whereIn('permission_id', $permissionIds)->delete();
        DB::table('permissions')->where('module', 'po-assets')->delete();
    }
};
