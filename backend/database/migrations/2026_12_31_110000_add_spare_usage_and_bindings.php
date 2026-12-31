<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('assets', function (Blueprint $table) {
            $table->string('usage_status', 20)->nullable()->after('ownership');
            $table->index('usage_status');
        });

        Schema::create('po_spare_bindings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('asset_id')->constrained('assets')->cascadeOnDelete();
            $table->foreignId('customer_po_id')->constrained('customer_pos')->cascadeOnDelete();
            $table->foreignId('customer_po_item_id')->constrained('customer_po_items')->cascadeOnDelete();
            $table->foreignId('origin_project_id')->nullable()->constrained('projects')->nullOnDelete();
            $table->foreignId('origin_customer_id')->nullable()->constrained('end_customers')->nullOnDelete();
            $table->timestamps();

            $table->unique('asset_id');
            $table->index(['customer_po_id', 'customer_po_item_id']);
        });

        DB::table('assets')
            ->whereNotNull('customer_po_id')
            ->whereNull('usage_status')
            ->update(['usage_status' => 'pending']);
    }

    public function down(): void
    {
        Schema::dropIfExists('po_spare_bindings');

        Schema::table('assets', function (Blueprint $table) {
            $table->dropIndex(['usage_status']);
            $table->dropColumn('usage_status');
        });
    }
};
