<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $this->replaceUnique('projects', ['code']);
        $this->replaceUnique('categories', ['name']);
        $this->replaceUnique('subcategories', ['category_id', 'name'], 'category_id');
        $this->replaceUnique('manufacturers', ['name']);
        $this->replaceUnique('models', ['manufacturer_id', 'name'], 'manufacturer_id');
        $this->replaceUnique('customers', ['code']);
        $this->replaceUnique('end_customers', ['code']);
        $this->replaceUnique('contracts', ['contract_number']);
    }

    public function down(): void
    {
        $this->restoreUnique('projects', ['code']);
        $this->restoreUnique('categories', ['name']);
        $this->restoreUnique('subcategories', ['category_id', 'name'], 'category_id');
        $this->restoreUnique('manufacturers', ['name']);
        $this->restoreUnique('models', ['manufacturer_id', 'name'], 'manufacturer_id');
        $this->restoreUnique('customers', ['code']);
        $this->restoreUnique('end_customers', ['code']);
        $this->restoreUnique('contracts', ['contract_number']);
    }

    /**
     * @param  list<string>  $columns
     */
    private function replaceUnique(string $table, array $columns, ?string $foreignKeyColumn = null): void
    {
        if ($foreignKeyColumn && ! Schema::hasIndex($table, [$foreignKeyColumn])) {
            Schema::table($table, function (Blueprint $blueprint) use ($foreignKeyColumn) {
                $blueprint->index($foreignKeyColumn);
            });
        }

        if (Schema::hasIndex($table, $columns, 'unique')) {
            Schema::table($table, function (Blueprint $blueprint) use ($columns) {
                $blueprint->dropUnique($columns);
            });
        }

        if (! Schema::hasIndex($table, $columns)) {
            Schema::table($table, function (Blueprint $blueprint) use ($columns) {
                $blueprint->index($columns);
            });
        }
    }

    /**
     * @param  list<string>  $columns
     */
    private function restoreUnique(string $table, array $columns, ?string $foreignKeyColumn = null): void
    {
        if (Schema::hasIndex($table, $columns) && ! Schema::hasIndex($table, $columns, 'unique')) {
            Schema::table($table, function (Blueprint $blueprint) use ($columns) {
                $blueprint->dropIndex($columns);
            });
        }

        if (! Schema::hasIndex($table, $columns, 'unique')) {
            Schema::table($table, function (Blueprint $blueprint) use ($columns) {
                $blueprint->unique($columns);
            });
        }

        if ($foreignKeyColumn && Schema::hasIndex($table, [$foreignKeyColumn]) && Schema::hasIndex($table, $columns, 'unique')) {
            Schema::table($table, function (Blueprint $blueprint) use ($foreignKeyColumn) {
                $blueprint->dropIndex([$foreignKeyColumn]);
            });
        }
    }
};
