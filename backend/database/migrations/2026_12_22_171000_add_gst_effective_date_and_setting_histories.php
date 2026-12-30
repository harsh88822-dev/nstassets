<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('gst_rates', function (Blueprint $table) {
            $table->date('effective_date')->nullable()->after('percent');
        });

        Schema::create('gst_rate_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('gst_rate_id')->constrained('gst_rates')->cascadeOnDelete();
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->decimal('old_percent', 5, 2)->nullable();
            $table->decimal('new_percent', 5, 2);
            $table->date('old_effective_date')->nullable();
            $table->date('new_effective_date');
            $table->timestamps();
        });

        Schema::create('currency_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('currency_id')->constrained('currencies')->cascadeOnDelete();
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->json('old_values')->nullable();
            $table->json('new_values');
            $table->timestamps();
        });

        $today = now()->toDateString();
        DB::table('gst_rates')->whereNull('effective_date')->update(['effective_date' => $today]);

        $keepId = DB::table('gst_rates')->whereNull('deleted_at')->orderByDesc('is_default')->orderBy('id')->value('id');
        if ($keepId) {
            DB::table('gst_rates')->whereNull('deleted_at')->where('id', '!=', $keepId)->update(['deleted_at' => now()]);
            $rate = DB::table('gst_rates')->where('id', $keepId)->first();
            DB::table('gst_rate_histories')->insert([
                'gst_rate_id' => $keepId,
                'changed_by' => null,
                'old_percent' => null,
                'new_percent' => $rate->percent,
                'old_effective_date' => null,
                'new_effective_date' => $rate->effective_date ?: $today,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        foreach (DB::table('currencies')->whereNull('deleted_at')->get() as $currency) {
            DB::table('currency_histories')->insert([
                'currency_id' => $currency->id,
                'changed_by' => null,
                'old_values' => null,
                'new_values' => json_encode([
                    'code' => $currency->code,
                    'name' => $currency->name,
                    'symbol' => $currency->symbol,
                    'is_default' => (bool) $currency->is_default,
                    'status' => $currency->status,
                ]),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('currency_histories');
        Schema::dropIfExists('gst_rate_histories');
        Schema::table('gst_rates', function (Blueprint $table) {
            $table->dropColumn('effective_date');
        });
    }
};
