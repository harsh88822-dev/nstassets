<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customer_pos', function (Blueprint $table) {
            $table->dropColumn(['gst_percent', 'price_with_gst']);
        });

        Schema::table('customer_po_items', function (Blueprint $table) {
            $table->dropColumn('price_with_gst');
        });

        Schema::dropIfExists('gst_rate_histories');
        Schema::dropIfExists('gst_rates');
    }

    public function down(): void
    {
        Schema::table('customer_pos', function (Blueprint $table) {
            $table->decimal('gst_percent', 5, 2)->default(18)->after('project_id');
            $table->decimal('price_with_gst', 14, 2)->default(0)->after('total_price');
        });

        Schema::table('customer_po_items', function (Blueprint $table) {
            $table->decimal('price_with_gst', 14, 2)->after('total_price');
        });
    }
};
