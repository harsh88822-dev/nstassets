<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class ReferenceDataSeeder extends Seeder
{
    public function run(): void
    {
        $statuses = [
            ['name' => 'Active', 'slug' => 'active', 'sort_order' => 1],
            ['name' => 'Inactive', 'slug' => 'inactive', 'sort_order' => 2],
            ['name' => 'In Stock', 'slug' => 'in_stock', 'sort_order' => 3],
            ['name' => 'Assigned', 'slug' => 'assigned', 'sort_order' => 4],
            ['name' => 'Under Maintenance', 'slug' => 'under_maintenance', 'sort_order' => 5],
            ['name' => 'Damaged', 'slug' => 'damaged', 'sort_order' => 6],
            ['name' => 'Retired', 'slug' => 'retired', 'sort_order' => 7],
            ['name' => 'Disposed', 'slug' => 'disposed', 'sort_order' => 8],
        ];

        foreach ($statuses as $status) {
            DB::table('asset_statuses')->updateOrInsert(
                ['slug' => $status['slug']],
                [
                    'name' => $status['name'],
                    'description' => null,
                    'is_system' => true,
                    'sort_order' => $status['sort_order'],
                    'is_active' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
            );
        }

        $settings = [
            'company_name' => 'nst pvt. ltd.',
            'application_name' => 'NST Assets',
            'timezone' => 'Asia/Kolkata',
            'date_format' => 'd M Y',
            'currency' => 'INR',
            'asset_id_prefix' => 'AST',
            'asset_id_pad' => 6,
            'product_number_prefix' => 'PRD',
            'product_number_pad' => 6,
            'qr_reference_prefix' => 'QR',
            'warranty_thresholds' => [90, 60, 30, 7, 0],
            'label_sizes' => [
                ['name' => 'Small', 'width_mm' => 50, 'height_mm' => 30],
                ['name' => 'Medium', 'width_mm' => 60, 'height_mm' => 40],
                ['name' => 'Large', 'width_mm' => 70, 'height_mm' => 50],
            ],
            'default_per_page' => 15,
            'max_upload_kb' => 10240,
        ];

        if (! DB::table('currencies')->whereNull('deleted_at')->exists()) {
            $currencyId = DB::table('currencies')->insertGetId([
                'code' => 'INR',
                'name' => 'Indian Rupee',
                'symbol' => '₹',
                'is_default' => true,
                'status' => 'active',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('currency_histories')->insert([
                'currency_id' => $currencyId,
                'changed_by' => null,
                'old_values' => null,
                'new_values' => json_encode([
                    'code' => 'INR',
                    'name' => 'Indian Rupee',
                    'symbol' => '₹',
                    'is_default' => true,
                    'status' => 'active',
                ]),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        foreach ($settings as $key => $value) {
            DB::table('settings')->updateOrInsert(
                ['key' => $key],
                [
                    'value' => json_encode($value),
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
            );
        }
    }
}
