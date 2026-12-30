<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->string('state')->nullable()->after('address');
        });

        Schema::table('end_customers', function (Blueprint $table) {
            $table->string('state')->nullable()->after('address');
        });
    }

    public function down(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->dropColumn('state');
        });

        Schema::table('end_customers', function (Blueprint $table) {
            $table->dropColumn('state');
        });
    }
};
