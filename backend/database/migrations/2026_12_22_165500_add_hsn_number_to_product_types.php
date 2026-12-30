<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('product_types', function (Blueprint $table) {
            $table->string('hsn_number', 8)->nullable()->after('product_number');
            $table->index('hsn_number');
        });
    }

    public function down(): void
    {
        Schema::table('product_types', function (Blueprint $table) {
            $table->dropIndex(['hsn_number']);
            $table->dropColumn('hsn_number');
        });
    }
};
