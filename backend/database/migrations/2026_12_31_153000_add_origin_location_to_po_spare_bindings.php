<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('po_spare_bindings', 'origin_location_id')) {
            Schema::table('po_spare_bindings', function (Blueprint $table) {
                $table->foreignId('origin_location_id')
                    ->nullable()
                    ->after('origin_customer_id')
                    ->constrained('locations')
                    ->nullOnDelete();
            });
        }

        DB::table('po_spare_bindings')
            ->orderBy('id')
            ->select('id', 'asset_id')
            ->chunkById(100, function ($bindings): void {
                foreach ($bindings as $binding) {
                    $locationId = DB::table('assets')->where('id', $binding->asset_id)->value('location_id');
                    DB::table('po_spare_bindings')
                        ->where('id', $binding->id)
                        ->whereNull('origin_location_id')
                        ->update(['origin_location_id' => $locationId]);
                }
            });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('po_spare_bindings', 'origin_location_id')) {
            return;
        }

        Schema::table('po_spare_bindings', function (Blueprint $table) {
            $table->dropConstrainedForeignId('origin_location_id');
        });
    }
};
