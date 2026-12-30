<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_pos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('po_number')->unique();
            $table->foreignId('customer_id')->constrained('customers')->restrictOnDelete();
            $table->string('customer_contact_person')->nullable();
            $table->string('customer_email')->nullable();
            $table->string('customer_phone', 40)->nullable();
            $table->foreignId('end_customer_id')->constrained('end_customers')->restrictOnDelete();
            $table->string('end_customer_contact_person')->nullable();
            $table->string('end_customer_email')->nullable();
            $table->string('end_customer_phone', 40)->nullable();
            $table->foreignId('project_id')->constrained('projects')->restrictOnDelete();
            $table->decimal('gst_percent', 5, 2)->default(18);
            $table->decimal('total_price', 14, 2)->default(0);
            $table->decimal('price_with_gst', 14, 2)->default(0);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['customer_id', 'project_id']);
        });

        Schema::create('customer_po_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_po_id')->constrained('customer_pos')->cascadeOnDelete();
            $table->foreignId('category_id')->constrained('categories')->restrictOnDelete();
            $table->foreignId('subcategory_id')->constrained('subcategories')->restrictOnDelete();
            $table->foreignId('product_type_id')->constrained('product_types')->restrictOnDelete();
            $table->text('description')->nullable();
            $table->decimal('qty', 12, 2);
            $table->decimal('unit_price', 14, 2);
            $table->decimal('total_price', 14, 2);
            $table->decimal('price_with_gst', 14, 2);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        $actions = ['view', 'create', 'edit', 'delete', 'export', 'manage'];
        $permissionIds = [];
        foreach ($actions as $action) {
            $existing = DB::table('permissions')->where('module', 'customer-pos')->where('action', $action)->value('id');
            $permissionIds[$action] = $existing ?: DB::table('permissions')->insertGetId([
                'module' => 'customer-pos',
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
        Schema::dropIfExists('customer_po_items');
        Schema::dropIfExists('customer_pos');

        $permissionIds = DB::table('permissions')->where('module', 'customer-pos')->pluck('id');
        DB::table('role_permissions')->whereIn('permission_id', $permissionIds)->delete();
        DB::table('permissions')->where('module', 'customer-pos')->delete();
    }
};
