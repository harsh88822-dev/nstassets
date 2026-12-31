<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('assets')
            ->whereNotNull('customer_po_id')
            ->where(function ($query): void {
                $query->whereNull('usage_status')->orWhere('usage_status', 'pending');
            })
            ->update(['usage_status' => 'installed']);
    }

    public function down(): void
    {
        // Saved serials stay installed. Spare marks are unchanged.
    }
};
