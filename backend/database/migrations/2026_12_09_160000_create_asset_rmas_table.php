<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('assets', function (Blueprint $table): void {
            $table->boolean('rma_replaced')->default(false)->after('serial_unique_key');
            $table->unsignedInteger('rma_count')->default(0)->after('rma_replaced');
            $table->string('original_serial_number')->nullable()->after('rma_count');
        });

        Schema::create('asset_rmas', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('asset_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_id')->nullable()->constrained()->nullOnDelete();
            $table->string('old_serial_number');
            $table->string('new_serial_number');
            $table->string('reason')->nullable();
            $table->foreignId('performed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('created_at');
            $table->index(['asset_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('asset_rmas');

        Schema::table('assets', function (Blueprint $table): void {
            $table->dropColumn(['rma_replaced', 'rma_count', 'original_serial_number']);
        });
    }
};
