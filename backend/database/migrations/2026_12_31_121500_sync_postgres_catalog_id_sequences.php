<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * @var list<string>
     */
    private array $tables = [
        'categories',
        'subcategories',
        'manufacturers',
        'models',
        'product_types',
        'projects',
        'locations',
        'customers',
        'end_customers',
        'contracts',
        'assets',
        'customer_pos',
        'customer_po_items',
        'identifier_sequences',
        'activity_logs',
        'users',
    ];

    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        foreach ($this->tables as $table) {
            if (! Schema::hasTable($table) || ! Schema::hasColumn($table, 'id')) {
                continue;
            }

            $sequence = DB::selectOne('select pg_get_serial_sequence(?, ?) as name', [$table, 'id']);
            if (! is_object($sequence) || ! is_string($sequence->name) || $sequence->name === '') {
                continue;
            }

            DB::statement(
                'select setval(?, coalesce((select max(id) from '.$table.'), 1), exists (select 1 from '.$table.'))',
                [$sequence->name],
            );
        }
    }

    public function down(): void
    {
        // Sequence positions are derived from current rows and are not reversed.
    }
};
