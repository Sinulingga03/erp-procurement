<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class TaxRateSeeder extends Seeder
{
    public function run(): void
    {
        $rates = [
            ['name' => 'Tanpa Pajak', 'rate' => 0.0000, 'active' => true, 'valid_from' => null, 'valid_to' => null],
            ['name' => 'PPN 10%',    'rate' => 0.1000, 'active' => true, 'valid_from' => null, 'valid_to' => null],
            ['name' => 'PPN 11%',    'rate' => 0.1100, 'active' => true, 'valid_from' => null, 'valid_to' => null],
            ['name' => 'PPN 12%',    'rate' => 0.1200, 'active' => true, 'valid_from' => null, 'valid_to' => null],
        ];

        foreach ($rates as $r) {
            DB::table('tax_rates')->updateOrInsert(
                ['name' => $r['name']],
                array_merge($r, ['updated_at' => now(), 'created_at' => now()])
            );
        }
    }
}
