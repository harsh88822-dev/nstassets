<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customer_pos', function (Blueprint $table) {
            $table->text('tender_description')->nullable()->after('tender_no');
        });
    }

    public function down(): void
    {
        Schema::table('customer_pos', function (Blueprint $table) {
            $table->dropColumn('tender_description');
        });
    }
};
