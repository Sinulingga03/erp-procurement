<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\User;
use App\Models\Vessel;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class MasterDataShowAllTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        User::firstOrCreate(
            ['email' => 'purchasing@sillo.test'],
            ['name' => 'Purchasing Test', 'password' => bcrypt('password')]
        );
    }

    private function user(): User
    {
        return User::where('email', 'purchasing@sillo.test')->first();
    }

    private function pageProps(string $url): array
    {
        $response = $this->actingAs($this->user())->get($url);
        $response->assertOk();

        return $response->viewData('page')['props'];
    }

    #[Test]
    public function vessels_page_can_render_every_row(): void
    {
        $this->seed(\Database\Seeders\CustomerVesselSeeder::class);

        $total = Vessel::where('is_active', true)->count();
        $this->assertGreaterThan(15, $total, 'Dataset harus lebih besar dari default 15 per halaman.');

        $props = $this->pageProps(route('vessels.index', ['per_page' => -1]));

        $this->assertSame($total, $props['vessels']['total']);
        $this->assertCount($total, $props['vessels']['data']);
        $this->assertSame(1, $props['vessels']['last_page']);
    }

    #[Test]
    public function customers_page_can_render_every_row(): void
    {
        $this->seed(\Database\Seeders\CustomerVesselSeeder::class);

        $total = Customer::where('is_active', true)->count();
        $this->assertGreaterThan(0, $total);

        $props = $this->pageProps(route('customers.index', ['per_page' => -1]));

        $this->assertSame($total, $props['customers']['total']);
        $this->assertCount($total, $props['customers']['data']);
        $this->assertSame(1, $props['customers']['last_page']);
    }

    #[Test]
    public function every_vessel_has_an_owner_mapping(): void
    {
        $this->seed(\Database\Seeders\CustomerVesselSeeder::class);

        $orphan = Vessel::where('is_active', true)
            ->where(fn ($q) => $q->whereNull('customer_id')->orWhere('customer_id', 0))
            ->count();

        $this->assertSame(0, $orphan, 'Semua kapal harus punya customer_id.');

        $props = $this->pageProps(route('vessels.index', ['per_page' => -1]));
        $rows = collect($props['vessels']['data']);
        $this->assertTrue(
            $rows->every(fn ($v) => ! empty($v['customer']['name'])),
            'Setiap baris kapal harus menampilkan nama owner.'
        );
    }
}
