<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['customers', 'end_customers'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->text('billing_address')->nullable()->after('phone');
                $table->string('billing_state')->nullable()->after('billing_address');
                $table->string('billing_city')->nullable()->after('billing_state');
                $table->text('shipping_address')->nullable()->after('billing_city');
                $table->string('shipping_state')->nullable()->after('shipping_address');
                $table->string('shipping_city')->nullable()->after('shipping_state');
            });

            DB::table($tableName)->orderBy('id')->each(function (object $row) use ($tableName): void {
                DB::table($tableName)->where('id', $row->id)->update([
                    'billing_address' => $row->address,
                    'billing_state' => $row->state,
                    'billing_city' => $row->city,
                ]);
            });

            Schema::table($tableName, function (Blueprint $table) {
                $table->dropColumn(['address', 'state', 'city']);
            });
        }
    }

    public function down(): void
    {
        foreach (['customers', 'end_customers'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->text('address')->nullable()->after('phone');
                $table->string('state')->nullable()->after('address');
                $table->string('city')->nullable()->after('state');
            });

            DB::table($tableName)->orderBy('id')->each(function (object $row) use ($tableName): void {
                DB::table($tableName)->where('id', $row->id)->update([
                    'address' => $row->billing_address,
                    'state' => $row->billing_state,
                    'city' => $row->billing_city,
                ]);
            });

            Schema::table($tableName, function (Blueprint $table) {
                $table->dropColumn([
                    'billing_address',
                    'billing_state',
                    'billing_city',
                    'shipping_address',
                    'shipping_state',
                    'shipping_city',
                ]);
            });
        }
    }
};
