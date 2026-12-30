<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('assets', function (Blueprint $table) {
            $table->foreignId('customer_po_id')->nullable()->after('project_id')->constrained('customer_pos')->nullOnDelete();
            $table->foreignId('customer_po_item_id')->nullable()->after('customer_po_id')->constrained('customer_po_items')->nullOnDelete();
            $table->unsignedInteger('po_unit_index')->nullable()->after('customer_po_item_id');
            $table->index(['customer_po_item_id', 'po_unit_index']);
        });

        Schema::create('po_asset_drafts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('customer_po_id')->constrained('customer_pos')->cascadeOnDelete();
            $table->json('payload');
            $table->timestamps();
            $table->unique(['user_id', 'customer_po_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('po_asset_drafts');

        Schema::table('assets', function (Blueprint $table) {
            $table->dropConstrainedForeignId('customer_po_id');
            $table->dropConstrainedForeignId('customer_po_item_id');
            $table->dropColumn('po_unit_index');
        });
    }
};
