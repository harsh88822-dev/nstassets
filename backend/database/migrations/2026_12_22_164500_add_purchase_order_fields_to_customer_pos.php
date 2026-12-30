<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customer_pos', function (Blueprint $table) {
            $table->string('purchase_order_number', 100)->nullable()->after('po_number');
            $table->date('purchase_order_date')->nullable()->after('purchase_order_number');
            $table->string('tender_no', 100)->nullable()->after('purchase_order_date');

            $table->index('purchase_order_number');
            $table->index('tender_no');
        });
    }

    public function down(): void
    {
        Schema::table('customer_pos', function (Blueprint $table) {
            $table->dropIndex(['purchase_order_number']);
            $table->dropIndex(['tender_no']);
            $table->dropColumn(['purchase_order_number', 'purchase_order_date', 'tender_no']);
        });
    }
};
