<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('vendor_order_items');
        Schema::dropIfExists('vendor_orders');
        Schema::dropIfExists('distributors');

        if (Schema::hasTable('identifier_sequences')) {
            DB::table('identifier_sequences')->where('sequence_key', 'like', 'vendor-order-%')->delete();
        }

        foreach (['vendor-orders', 'distributors'] as $module) {
            $permissionIds = DB::table('permissions')->where('module', $module)->pluck('id');
            DB::table('role_permissions')->whereIn('permission_id', $permissionIds)->delete();
            DB::table('permissions')->where('module', $module)->delete();
        }
    }

    public function down(): void
    {
        // The removed modules are not restored.
    }
};
