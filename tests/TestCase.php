<?php

namespace Tests;

use App\Models\Customer;
use App\Models\Item;
use App\Models\TaxRate;
use App\Models\Unit;
use App\Models\User;
use App\Models\Vessel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Spatie\Permission\Models\Role;

abstract class TestCase extends BaseTestCase
{
    // Setiap test menjalankan migrasi penuh pada database test terpisah
    // (erp_procurement_testing), tidak pernah pada database aplikasi.
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $connection = config('database.default');
        $database = (string) config("database.connections.{$connection}.database");

        // Guard keras: test hanya boleh menyentuh database khusus test.
        if ($database !== 'erp_procurement_testing') {
            $this->fail("Test DB tidak aman: {$connection}/{$database}. Gunakan erp_procurement_testing.");
        }

        $this->seedBaseData();
    }

    /** Role dasar + akun admin agar test tidak bergantung pada data production. */
    private function seedBaseData(): void
    {
        $roles = [
            'super-admin', 'admin-procurement', 'pic-purchasing',
            'finance-admin', 'finance', 'logistik', 'it-admin',
            'manajemen-purchasing',
        ];

        foreach ($roles as $role) {
            Role::firstOrCreate([
                'name' => $role,
                'guard_name' => 'web',
            ]);
        }

        $admin = User::firstOrCreate(
            ['email' => 'doski@sillo.group'],
            ['name' => 'Admin Test', 'password' => bcrypt('password')]
        );
        $admin->syncRoles(['super-admin']);

        // Akun fixture yang dipakai test lama.
        $procAdmin = User::firstOrCreate(
            ['email' => 'admin@sillo.test'],
            ['name' => 'Admin Procurement Test', 'password' => bcrypt('password')]
        );
        $procAdmin->syncRoles(['admin-procurement']);

        $pic = User::firstOrCreate(
            ['email' => 'purchasing@sillo.test'],
            ['name' => 'Purchasing Test', 'password' => bcrypt('password')]
        );
        $pic->syncRoles(['pic-purchasing']);

        // Master data minimal: beberapa test memakai Customer::first() dst.
        $customer = Customer::firstOrCreate(
            ['code' => 'CUST-SEED-01'],
            ['name' => 'PT Sillo Nusantara', 'is_active' => true]
        );

        Vessel::firstOrCreate(
            ['code' => 'VES-SEED-01'],
            ['customer_id' => $customer->id, 'name' => 'KM Sillo Sejahtera', 'is_active' => true]
        );

        $unit = Unit::firstOrCreate(
            ['code' => 'PCS'],
            ['name' => 'Piece', 'is_active' => true]
        );

        Item::firstOrCreate(
            ['code' => 'ITEM-SEED-01'],
            ['name' => 'Safety Helmet Standard', 'unit_id' => $unit->id, 'is_active' => true]
        );

        // Pajak dasar untuk fitur pemilihan pajak pada input harga.
        foreach ([
            ['name' => 'Tanpa Pajak', 'rate' => 0],
            ['name' => 'PPN 10%', 'rate' => 0.10],
            ['name' => 'PPN 11%', 'rate' => 0.11],
            ['name' => 'PPN 12%', 'rate' => 0.12],
        ] as $tax) {
            TaxRate::firstOrCreate(['name' => $tax['name']], ['rate' => $tax['rate'], 'active' => true]);
        }
    }
}
