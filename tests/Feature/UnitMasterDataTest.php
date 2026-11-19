<?php

namespace Tests\Feature;

use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class UnitMasterDataTest extends TestCase
{
    use DatabaseTransactions;

    /** Distinct kode_master from unit_master_20261110_095118.csv */
    private array $expectedCodes = [
        'BAR', 'BOX', 'BTL', 'CAN', 'COIL', 'DRM', 'DZN', 'GR', 'GRS', 'HARI',
        'IBC', 'JAM', 'JASA', 'KG', 'LBR', 'LOT', 'LTR', 'LUMPSUM', 'M2', 'MTR',
        'ORG', 'PAIL', 'PAK', 'PCS', 'PRS', 'RIM', 'ROL', 'SET', 'STR', 'TON',
        'TRP', 'TUB', 'UNIT', 'PKG',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        User::firstOrCreate(
            ['email' => 'purchasing@sillo.test'],
            ['name' => 'Purchasing Test', 'password' => bcrypt('password')]
        );

        $role = \Spatie\Permission\Models\Role::firstOrCreate(['name' => 'super-admin']);
        $this->user()->syncRoles([$role]);
    }

    private function user(): User
    {
        return User::where('email', 'purchasing@sillo.test')->first();
    }

    #[Test]
    public function unit_seeder_registers_every_code_from_csv(): void
    {
        $this->seed(\Database\Seeders\UnitSeeder::class);

        foreach ($this->expectedCodes as $code) {
            $this->assertTrue(
                Unit::where('code', $code)->exists(),
                "Satuan dengan kode {$code} belum ada di master data."
            );
        }
    }

    #[Test]
    public function unit_codes_are_unique_and_named(): void
    {
        $this->seed(\Database\Seeders\UnitSeeder::class);

        $this->assertSame(
            Unit::count(),
            Unit::distinct()->count('code'),
            'Tidak boleh ada kode satuan duplikat.'
        );

        $this->assertSame(
            0,
            Unit::whereNull('name')->orWhere('name', '')->count(),
            'Setiap satuan harus punya nama.'
        );
    }

    #[Test]
    public function units_page_can_render_every_row(): void
    {
        $this->seed(\Database\Seeders\UnitSeeder::class);

        $response = $this->actingAs($this->user())->get(route('units.index', ['per_page' => -1]));
        $response->assertOk();

        $props = $response->viewData('page')['props'];
        $total = Unit::count();

        // per_page=-1 returns a plain array, not paginator
        $this->assertIsArray($props['units']);
        $this->assertCount($total, $props['units']);
    }

    #[Test]
    public function extraction_maps_csv_codes_to_unit_ids(): void
    {
        $this->seed(\Database\Seeders\UnitSeeder::class);

        $service = app(\App\Services\Extraction\ExtractionService::class);
        $method = new \ReflectionMethod($service, 'resolveUnit');
        $method->setAccessible(true);

        foreach (['PCS', 'DZN', 'TON', 'GR', 'ROL', 'LBR', 'JAM', 'JASA', 'PKG'] as $code) {
            $this->assertNotNull(
                $method->invoke($service, $code),
                "Kode {$code} gagal dipetakan ke master satuan."
            );
        }
    }
}