<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customer_po_items', function (Blueprint $table) {
            $table->string('active_passive', 16)->nullable()->after('product_type_id');
        });
    }

    public function down(): void
    {
        Schema::table('customer_po_items', function (Blueprint $table) {
            $table->dropColumn('active_passive');
        });
    }
};
