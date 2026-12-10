<?php

namespace Database\Seeders;

use App\Models\Company;
use App\Models\Customer;
use App\Models\Item;
use App\Models\Unit;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // 1. Roles
        $roles = [
            'super-admin',
            'finance-admin',
            'it-admin',
            'pic-purchasing',
            'admin-procurement',
            'manajemen-purchasing',
            'logistik',
            'finance',
        ];

        foreach ($roles as $role) {
            Role::firstOrCreate(['name' => $role]);
        }

        // 2. Users per role
        $users = [
            [
                'name' => 'Doski (Super Admin)',
                'email' => 'admin@sillo.test',
                'password' => Hash::make('password'),
                'role' => 'super-admin',
            ],
            [
                'name' => 'Budi Santoso (PIC Purchasing)',
                'email' => 'purchasing@sillo.test',
                'password' => Hash::make('password'),
                'role' => 'pic-purchasing',
            ],
            [
                'name' => 'Siti Rahma (Admin Procurement)',
                'email' => 'procurement@sillo.test',
                'password' => Hash::make('password'),
                'role' => 'admin-procurement',
            ],
            [
                'name' => 'Agus Logistik',
                'email' => 'logistik@sillo.test',
                'password' => Hash::make('password'),
                'role' => 'logistik',
            ],
            [
                'name' => 'Dewi Finance',
                'email' => 'finance@sillo.test',
                'password' => Hash::make('password'),
                'role' => 'finance-admin',
            ],
        ];

        foreach ($users as $u) {
            $role = $u['role'];
            unset($u['role']);
            $user = User::firstOrCreate(['email' => $u['email']], $u);
            $user->assignRole($role);
        }

        // 3. Multi-tenant PT / CV internal (Sillo Group)
        $companies = [
            [
                'code' => 'SIM',
                'name' => 'PT. Sillo Maritime Perdana Tbk',
                'type' => 'PT',
                'address' => 'Plaza SUA Lt. 8, Jl. TB Simatupang No. 8, Jakarta Selatan',
                'npwp' => '01.234.567.8-012.000',
                'is_active' => true,
            ],
            [
                'code' => 'TIP',
                'name' => 'PT. Trans Inti Paragon',
                'type' => 'PT',
                'address' => 'Jakarta Selatan',
                'npwp' => '02.345.678.9-013.000',
                'is_active' => true,
            ],
            [
                'code' => 'CJA',
                'name' => 'PT. Cahaya Jaya Abadi',
                'type' => 'PT',
                'address' => 'Jakarta Selatan',
                'npwp' => '03.456.789.0-014.000',
                'is_active' => true,
            ],
            [
                'code' => 'KTS',
                'name' => 'PT. Karya Tama Sillo',
                'type' => 'PT',
                'address' => 'Jakarta Selatan',
                'npwp' => '04.567.890.1-015.000',
                'is_active' => true,
            ],
            [
                'code' => 'LSM',
                'name' => 'PT. Logistik Sukses Mandiri',
                'type' => 'PT',
                'address' => 'Jakarta',
                'npwp' => '05.678.901.2-016.000',
                'is_active' => true,
            ],
            [
                'code' => 'BMS',
                'name' => 'CV. Bina Mitra Samudera',
                'type' => 'CV',
                'address' => 'Jakarta',
                'npwp' => '06.789.012.3-017.000',
                'is_active' => true,
            ],
        ];

        foreach ($companies as $c) {
            Company::firstOrCreate(['code' => $c['code']], $c);
        }

        // 4. Units
        $this->call(UnitSeeder::class);

        // 5. Customers & Vessels
        $customer = Customer::firstOrCreate(
            ['code' => 'CUST-001'],
            [
                'name' => 'PT Pertamina Trans Kontinental',
                'address' => 'Jl. Merdeka No. 12, Jakarta',
                'npwp' => '01.111.222.3-444.000',
                'phone' => '021-5551234',
                'email' => 'procurement@ptk.test',
                'contacts' => json_encode([
                    ['name' => 'Ir. Hendra', 'role' => 'Procurement Manager', 'phone' => '021-5551234', 'email' => 'procurement@ptk.test'],
                ]),
            ]
        );

        // 6. Vendors
        $vendors = [
            [
                'code' => 'VEND-001',
                'name' => 'PT Lautan Bahari Sejahtera',
                'address' => 'Kawasan Pelabuhan Tanjung Priok Blok B3, Jakarta Utara',
                'phone' => '021-43901122',
                'email' => 'sales@lautanbahari.test',
                'default_top_days' => 30,
            ],
            [
                'code' => 'VEND-002',
                'name' => 'CV Sumber Teknik Perkapalan',
                'address' => 'Jl. Samudera Raya No. 45, Surabaya',
                'phone' => '031-7788990',
                'email' => 'kontak@sumberteknik.test',
                'default_top_days' => 14,
            ],
            [
                'code' => 'VEND-003',
                'name' => 'PT Pelumas Nusantara Gemilang',
                'address' => 'Kawasan Industri Pulo Gadung, Jakarta Timur',
                'phone' => '021-8899001',
                'email' => 'order@pelumasnusantara.test',
                'default_top_days' => 45,
            ],
        ];

        foreach ($vendors as $v) {
            Vendor::firstOrCreate(['code' => $v['code']], $v);
        }

        // 7. Master Items
        $pcs = Unit::where('code', 'PCS')->first();
        $pail = Unit::where('code', 'PAIL')->first();
        $mtr = Unit::where('code', 'MTR')->first();
        $set = Unit::where('code', 'SET')->first();

        $items = [
            ['code' => 'ITM-001', 'name' => 'Oli Mesin Diesel Meditran SX 15W-40', 'unit_id' => $pail->id, 'category' => 'Lubricants', 'reference_price' => 850000],
            ['code' => 'ITM-002', 'name' => 'Filter Solar Fleetguard FF5052', 'unit_id' => $pcs->id, 'category' => 'Spare Parts', 'reference_price' => 125000],
            ['code' => 'ITM-003', 'name' => 'Filter Oli Fleetguard LF16015', 'unit_id' => $pcs->id, 'category' => 'Spare Parts', 'reference_price' => 175000],
            ['code' => 'ITM-004', 'name' => 'Tali Tambat Polypropylene 8 Strand 45mm', 'unit_id' => $mtr->id, 'category' => 'Deck Equipment', 'reference_price' => 95000],
            ['code' => 'ITM-005', 'name' => 'Safety Helmet Petzl Vertex Best', 'unit_id' => $pcs->id, 'category' => 'Safety / APD', 'reference_price' => 450000],
            ['code' => 'ITM-006', 'name' => 'Life Jacket SOLAS Grade A', 'unit_id' => $pcs->id, 'category' => 'Safety / APD', 'reference_price' => 320000],
            ['code' => 'ITM-007', 'name' => 'Gasket Kit Main Engine Yanmar 6EY17W', 'unit_id' => $set->id, 'category' => 'Spare Parts', 'reference_price' => 3800000],
            ['code' => 'ITM-008', 'name' => 'Kertas HVS A4 80gr PaperOne (ATK GA Kantor)', 'unit_id' => $pcs->id, 'category' => 'ATK / GA', 'reference_price' => 55000],
        ];

        foreach ($items as $item) {
            Item::firstOrCreate(['code' => $item['code']], $item);
        }

        // 8. Tax Rates (Smart Request-to-Quotation)
        $this->call([
            CustomerVesselSeeder::class,
            UnitSeeder::class,
            PurchasingUserSeeder::class,
        ]);
    }
}
