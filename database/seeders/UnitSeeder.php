<?php

namespace Database\Seeders;

use App\Models\Unit;
use Illuminate\Database\Seeder;

class UnitSeeder extends Seeder
{
    /**
     * Units derived from unit_master_20261110_095118.csv analysis.
     * Each entry: code => [name, category, base_unit, conversion_factor]
     * Note: category, base_unit, conversion_factor are for documentation;
     *       only code and name are persisted in the units table.
     */
    public function run(): void
    {
        $units = [
            // Count units
            'BAR'       => ['name' => 'Batang / Lonjor',       'category' => 'count', 'base' => 'BAR', 'factor' => 1],
            'BTL'       => ['name' => 'Botol / Bottle',        'category' => 'count', 'base' => 'BTL', 'factor' => 1],
            'CAN'       => ['name' => 'Kaleng / Can',          'category' => 'count', 'base' => 'CAN', 'factor' => 1],
            'COIL'      => ['name' => 'Coil / Kumparan',       'category' => 'count', 'base' => 'COIL', 'factor' => 1],
            'DRM'       => ['name' => 'Drum',                  'category' => 'count', 'base' => 'DRM', 'factor' => 1],
            'IBC'       => ['name' => 'IBC Tank',              'category' => 'count', 'base' => 'IBC', 'factor' => 1],
            'LBR'       => ['name' => 'Lembar / Sheet',        'category' => 'count', 'base' => 'LBR', 'factor' => 1],
            'LOT'       => ['name' => 'Lot',                   'category' => 'lump',  'base' => 'LOT', 'factor' => 1],
            'LUMPSUM'   => ['name' => 'Lumpsum',               'category' => 'lump',  'base' => 'LUMPSUM', 'factor' => 1],
            'M2'        => ['name' => 'Meter persegi',         'category' => 'area',  'base' => 'M2', 'factor' => 1],
            'ORG'       => ['name' => 'Orang',                 'category' => 'people','base' => 'ORG', 'factor' => 1],
            'PAIL'      => ['name' => 'Pail / Ember',          'category' => 'count', 'base' => 'PAIL', 'factor' => 1],
            'PAK'       => ['name' => 'Pak / Kemasan',         'category' => 'count', 'base' => 'PAK', 'factor' => 1],
            'PCS'       => ['name' => 'Piece / Buah',          'category' => 'count', 'base' => 'PCS', 'factor' => 1],
            'PRS'       => ['name' => 'Pasang / Pair',         'category' => 'count', 'base' => 'PRS', 'factor' => 1],
            'RIM'       => ['name' => 'Rim',                   'category' => 'count', 'base' => 'LBR', 'factor' => 500],
            'ROL'       => ['name' => 'Roll',                  'category' => 'count', 'base' => 'ROL', 'factor' => 1],
            'SET'       => ['name' => 'Set',                   'category' => 'count', 'base' => 'SET', 'factor' => 1],
            'STR'       => ['name' => 'Strip',                 'category' => 'count', 'base' => 'STR', 'factor' => 1],
            'TRP'       => ['name' => 'Trip',                  'category' => 'service','base' => 'TRP', 'factor' => 1],
            'TUB'       => ['name' => 'Tube',                  'category' => 'count', 'base' => 'TUB', 'factor' => 1],
            'UNIT'      => ['name' => 'Unit (sistem/aset)',    'category' => 'system','base' => 'UNIT', 'factor' => 1],

            // Composite / derived
            'BOX'       => ['name' => 'Box / Dus',             'category' => 'count', 'base' => 'BOX', 'factor' => 1],
            'BUAH'      => ['name' => 'Buah',                  'category' => 'count', 'base' => 'PCS', 'factor' => 1],
            'DZN'       => ['name' => 'Lusin / Dozen',         'category' => 'count', 'base' => 'PCS', 'factor' => 12],
            'GR'        => ['name' => 'Gram',                  'category' => 'mass',  'base' => 'KG',  'factor' => 0.001],
            'GRS'       => ['name' => 'Gross',                 'category' => 'count', 'base' => 'PCS', 'factor' => 144],
            'HARI'      => ['name' => 'Hari',                  'category' => 'time',  'base' => 'HARI', 'factor' => 1],
            'JAM'       => ['name' => 'Jam',                   'category' => 'time',  'base' => 'JAM', 'factor' => 1],
            'JASA'      => ['name' => 'Jasa / Pekerjaan',      'category' => 'service','base' => 'JASA', 'factor' => 1],
            'KG'        => ['name' => 'Kilogram',              'category' => 'mass',  'base' => 'KG',  'factor' => 1],
            'LTR'       => ['name' => 'Liter',                 'category' => 'volume','base' => 'LTR', 'factor' => 1],
            'MTR'       => ['name' => 'Meter',                 'category' => 'length','base' => 'MTR', 'factor' => 1],
            'PKG'       => ['name' => 'Package',               'category' => 'count', 'base' => 'PKG', 'factor' => 1],
            'TON'       => ['name' => 'Ton',                   'category' => 'mass',  'base' => 'KG',  'factor' => 1000],
        ];

        foreach ($units as $code => $data) {
            Unit::updateOrCreate(
                ['code' => $code],
                ['name' => $data['name'], 'is_active' => true]
            );
        }

        $this->command->info('Units seeded: ' . count($units) . ' codes processed.');
    }
}