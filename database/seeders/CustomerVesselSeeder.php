<?php

namespace Database\Seeders;

use App\Models\Customer;
use App\Models\Vessel;
use Illuminate\Database\Seeder;

class CustomerVesselSeeder extends Seeder
{
    /**
     * Sumber data otoritatif: daftar kapal -> perusahaan langsung dari user.
     * Total 53 kapal/unit + pemetaan owner resmi.
     */
    public function run(): void
    {
        $rows = [
            ['name' => 'ALEJANDRO',          'owner' => 'PT LINTAS UTAMA LINE',          'code' => 'ALE'],
            ['name' => 'ALTAIR',             'owner' => 'PT OCEAN NIAGA MARITIM',        'code' => 'ALT'],
            ['name' => 'CATALINA',           'owner' => 'PT AEROSIA NIRWANA INDONESIA',  'code' => 'AC'],
            ['name' => 'CB S ELEANOR',       'owner' => 'PT SILLO MARITIM PERDANA',      'code' => 'ELN'],
            ['name' => 'CB S HERMES',        'owner' => 'PT SILLO MARITIM PERDANA',      'code' => 'HRM'],
            ['name' => 'CREWING',            'owner' => 'PT ROMA MARITIME MANAJEMEN',    'code' => 'CRW'],
            ['name' => 'CRUZ',               'owner' => 'PT SMU TRANSLINER',             'code' => 'CZ'],
            ['name' => 'FEDERAL II',         'owner' => 'PT EASTERN JASON',              'code' => 'FED'],
            ['name' => 'GAS QUILA',          'owner' => 'PT CASSA MEGA LAUTAN',          'code' => 'QUI'],
            ['name' => 'GAS BENUA',          'owner' => 'PT GOLDEN PRIMA MARITIM',       'code' => 'GB'],
            ['name' => 'GAS SUASA',          'owner' => 'PT GOLDEN BENUA MARITIM',       'code' => 'GSA'],
            ['name' => 'GAS ROYALE',         'owner' => 'PT SEA TRANSPORT LINE',         'code' => 'RYL'],
            ['name' => 'GEGER LINTANG',      'owner' => 'PT HYC SEALION INDONESIA',      'code' => 'GL'],
            ['name' => 'GAS SOFIA',          'owner' => 'PT GOLDEN BENUA MARITIM',       'code' => 'GSF'],
            ['name' => 'GOLDEN ISAIA',       'owner' => 'PT GOLDEN PRIMA MARITIM',       'code' => 'GIS'],
            ['name' => 'HENDROPRIYONO III',  'owner' => 'PT PETROCEAN INDO PASIFIK',     'code' => 'HP3'],
            ['name' => 'HEAD OFFICE',        'owner' => 'PT SILLO MARITIM PERDANA',      'code' => 'HO'],
            ['name' => 'INA TUNI',           'owner' => 'PT SILLO MARITIM PERDANA',      'code' => 'ITN'],
            ['name' => 'INA WAKA',           'owner' => 'PT SILLO MARITIM PERDANA',      'code' => 'IWK'],
            ['name' => 'INA PERMATA 1',      'owner' => 'PT ANUGERAH ARMADA LAUTAN',     'code' => 'IP1'],
            ['name' => 'INA PERMATA 2',      'owner' => 'PT SILLO MARITIM PERDANA',      'code' => 'IP2'],
            ['name' => 'INA SELA',           'owner' => 'PT SILLO MARITIM PERDANA',      'code' => 'ISL'],
            ['name' => 'KIRANA TRITYA',      'owner' => 'PT AEROSIA NIRWANA INDONESIA',  'code' => 'KTR'],
            ['name' => 'KYLIE S',            'owner' => 'PT SUASA BENUA SUKSES',         'code' => 'KYL'],
            ['name' => 'KIRANA DWITYA',      'owner' => 'PT SMU TRANSLINER',             'code' => 'KD'],
            ['name' => 'MEGAN ZOUVES 1',      'owner' => 'PT SUASA CRYSTAL LAUTAN',       'code' => 'MZ1'],
            ['name' => 'NMS SAPPHIRE',       'owner' => 'PT NEWPORT GEMILANG JAYA',      'code' => 'NMS'],
            ['name' => 'SHIP 111',           'owner' => 'PT SUASA BENUA SUKSES',         'code' => '111'],
            ['name' => 'SHIP 112',           'owner' => 'PT SUASA BENUA SUKSES',         'code' => '112'],
            ['name' => 'SHIP 114',           'owner' => 'PT SILLO MARITIM PERDANA',      'code' => '114'],
            ['name' => 'SHIP 115',           'owner' => 'PT SUASA BENUA SUKSES',         'code' => '115'],
            ['name' => 'S ANNA',             'owner' => 'PT SUASA BENUA SUKSES',         'code' => 'ANN'],
            ['name' => 'S CATHRINA',         'owner' => 'PT SUASA BENUA SUKSES',         'code' => 'CAT'],
            ['name' => 'S CHARIS',           'owner' => 'PT MARITIM PERKASA LINE',       'code' => 'SCH'],
            ['name' => 'S FAITH',            'owner' => 'PT GHS MARITIME PERDANA',       'code' => 'FTH'],
            ['name' => 'S GRACE',            'owner' => 'PT SILLO MARITIME PERDANA',     'code' => 'GRC'],
            ['name' => 'S SHAKYRA',          'owner' => 'PT GHS MARITIM INDONESIA',      'code' => 'SSH'],
            ['name' => 'S ISAAC',            'owner' => 'PT SUASA BENUA SUKSES',         'code' => 'ISA'],
            ['name' => 'S OLIVER',           'owner' => 'PT SUASA BENUA MARITIM',        'code' => 'SOL'],
            ['name' => 'S NICOLEEN',         'owner' => 'PT NEWPORT GEMILANG JAYA',      'code' => 'NCL'],
            ['name' => 'S KYLIAN',           'owner' => 'PT COSMOCEAN SAMUDRA PASIFIK',  'code' => 'KYLN'],
            ['name' => 'S LAURENT',          'owner' => 'PT ASIA BAHARI SEJAHTERA',      'code' => 'SLR'],
            ['name' => 'S VIVIENNE',         'owner' => 'PT SUASA BENUA SUKSES',         'code' => 'VIV'],
            ['name' => 'S XAVIER',           'owner' => 'PT SUASA BENUA SUKSES',         'code' => 'XAV'],
            ['name' => 'SCARLET MELINDA',    'owner' => 'PT TRITUNGGAL MITRA SAMUDERA',  'code' => 'SCR'],
            ['name' => 'MML 01',             'owner' => 'PT SEGARA LAJU PERKASA',        'code' => 'M01'],
            ['name' => 'MML 02',             'owner' => 'PT SEGARA LAJU PERKASA',        'code' => 'M02'],
            ['name' => 'MML 04',             'owner' => 'PT SEGARA LAJU PERKASA',        'code' => 'M04'],
            ['name' => 'MAHOGANDI BANDA',    'owner' => 'PT SEGARA LAJU PERKASA',        'code' => 'MB'],
            ['name' => 'TIANO',              'owner' => 'PT INDO SAMUDERA MARITIM',      'code' => 'TNO'],
            ['name' => 'NPS',                'owner' => 'MEGA MAROCI LINES',             'code' => 'NPS'],
            ['name' => 'S DIEGO',            'owner' => 'PT GARUDA LINTAS SUKSES',       'code' => 'SDG'],
            ['name' => 'FSO HIDAYAH',        'owner' => 'PETROCEAN INDO PASIFIK',        'code' => 'HDY'],
        ];

        $seq = (int) Customer::withTrashed()->count();

        foreach ($rows as $r) {
            $ownerName = trim($r['owner']);

            $customer = Customer::withoutTrashed()
                ->whereRaw('UPPER(name) = ?', [mb_strtoupper($ownerName)])
                ->first();

            if (! $customer) {
                $customer = Customer::create([
                    'code'      => sprintf('CUST-%03d', ++$seq),
                    'name'      => $ownerName,
                    'is_active' => true,
                ]);
            }

            $cleanCode = rtrim($r['code'], '/');
            $vessel = Vessel::withoutTrashed()
                ->where('code', $r['code'])
                ->orWhere('code', $cleanCode)
                ->first();

            if ($vessel) {
                $vessel->update([
                    'code'        => $r['code'],
                    'name'        => $r['name'],
                    'customer_id' => $customer->id,
                    'is_active'   => true,
                ]);
            } else {
                Vessel::create([
                    'code'        => $r['code'],
                    'name'        => $r['name'],
                    'customer_id' => $customer->id,
                    'is_active'   => true,
                ]);
            }
        }
    }
}
