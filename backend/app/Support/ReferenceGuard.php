<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ReferenceGuard
{
    public static function count(string $table, string $column, int $id, bool $softDeletes = true): int
    {
        $query = DB::table($table)->where($column, $id);

        if ($softDeletes) {
            $query->whereNull('deleted_at');
        }

        return $query->count();
    }

    /**
     * @param  array<string, int>  $counts
     */
    public static function assertNone(array $counts): void
    {
        $used = [];

        foreach ($counts as $label => $count) {
            if ($count > 0) {
                $used[] = $label;
            }
        }

        if ($used !== []) {
            throw ValidationException::withMessages([
                'record' => 'This record is used by '.implode(', ', $used).'. Set its status to Inactive instead of deleting it.',
            ]);
        }
    }
}
