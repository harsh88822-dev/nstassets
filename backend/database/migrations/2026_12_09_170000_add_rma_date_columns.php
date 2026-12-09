<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('assets', function (Blueprint $table): void {
            $table->date('rma_date')->nullable()->after('original_serial_number');
        });

        Schema::table('asset_rmas', function (Blueprint $table): void {
            $table->date('rma_date')->nullable()->after('reason');
        });

        DB::table('asset_rmas')
            ->whereNull('rma_date')
            ->update(['rma_date' => DB::raw('DATE(created_at)')]);

        $latest = DB::table('asset_rmas')
            ->select('asset_id', DB::raw('MAX(rma_date) as latest_rma_date'))
            ->groupBy('asset_id')
            ->get();

        foreach ($latest as $row) {
            DB::table('assets')
                ->where('id', $row->asset_id)
                ->update(['rma_date' => $row->latest_rma_date]);
        }
    }

    public function down(): void
    {
        Schema::table('asset_rmas', function (Blueprint $table): void {
            $table->dropColumn('rma_date');
        });

        Schema::table('assets', function (Blueprint $table): void {
            $table->dropColumn('rma_date');
        });
    }
};
