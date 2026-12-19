<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('locations', function (Blueprint $table) {
            $table->string('state')->nullable()->after('name');
            $table->string('city')->nullable()->after('state');
        });

        $rows = DB::table('locations')->select('id', 'parent_id', 'type', 'name')->get()->keyBy('id');

        foreach ($rows as $row) {
            $state = $row->type === 'state' ? $row->name : null;
            $city = $row->type === 'city' ? $row->name : null;
            $parentId = $row->parent_id;

            while ($parentId && isset($rows[$parentId])) {
                $parent = $rows[$parentId];
                if ($parent->type === 'state' && $state === null) {
                    $state = $parent->name;
                }
                if ($parent->type === 'city' && $city === null) {
                    $city = $parent->name;
                }
                $parentId = $parent->parent_id;
            }

            if ($state !== null || $city !== null) {
                DB::table('locations')->where('id', $row->id)->update([
                    'state' => $state,
                    'city' => $city,
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('locations', function (Blueprint $table) {
            $table->dropColumn(['state', 'city']);
        });
    }
};
