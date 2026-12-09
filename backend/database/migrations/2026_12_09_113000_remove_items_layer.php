<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('assets', 'item_id')) {
            Schema::table('assets', function (Blueprint $table) {
                $table->dropConstrainedForeignId('item_id');
            });
        }

        if (Schema::hasColumn('product_types', 'item_id')) {
            Schema::table('product_types', function (Blueprint $table) {
                $table->dropConstrainedForeignId('item_id');
            });
        }

        Schema::dropIfExists('items');
    }

    public function down(): void
    {
        if (! Schema::hasTable('items')) {
            Schema::create('items', function (Blueprint $table) {
                $table->id();
                $table->foreignId('category_id')->constrained()->restrictOnDelete();
                $table->foreignId('subcategory_id')->constrained()->restrictOnDelete();
                $table->string('name');
                $table->text('description')->nullable();
                $table->string('status', 32)->default('active');
                $table->timestamps();
                $table->softDeletes();

                $table->unique(['subcategory_id', 'name']);
            });
        }

        if (! Schema::hasColumn('product_types', 'item_id')) {
            Schema::table('product_types', function (Blueprint $table) {
                $table->foreignId('item_id')->nullable()->constrained()->restrictOnDelete();
            });
        }

        if (! Schema::hasColumn('assets', 'item_id')) {
            Schema::table('assets', function (Blueprint $table) {
                $table->foreignId('item_id')->nullable()->constrained()->restrictOnDelete();
            });
        }
    }
};
