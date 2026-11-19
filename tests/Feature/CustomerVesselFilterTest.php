<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\User;
use App\Models\Vessel;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class CustomerVesselFilterTest extends TestCase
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

    #[Test]
    public function create_request_page_ships_customer_id_on_every_vessel(): void
    {
        $this->seed(\Database\Seeders\CustomerVesselSeeder::class);

        $response = $this->actingAs(User::where('email', 'purchasing@sillo.test')->first())
            ->get(route('requests.create'));

        $response->assertOk();

        $props = $response->viewData('page')['props'];
        $this->assertNotEmpty($props['vessels']);

        foreach ($props['vessels'] as $vessel) {
            $this->assertArrayHasKey('customer_id', $vessel);
        }
    }

    #[Test]
    public function vessels_group_under_the_right_owner(): void
    {
        $this->seed(\Database\Seeders\CustomerVesselSeeder::class);

        $customer = Customer::where('name', 'PT SILLO MARITIM PERDANA')
            ->orWhere('name', 'PT SILLO MARITIME PERDANA')
            ->firstOrFail();
        $names = Vessel::where('customer_id', $customer->id)
            ->orderBy('code')
            ->pluck('name')
            ->map(fn ($n) => strtoupper($n))
            ->all();

        $this->assertContains('CB S HERMES', $names);
        $this->assertContains('CB S ELEANOR', $names);
        $this->assertGreaterThanOrEqual(5, count($names));
    }

    #[Test]
    public function single_vessel_owner_has_exactly_one_ship(): void
    {
        $this->seed(\Database\Seeders\CustomerVesselSeeder::class);

        $customer = Customer::where('name', 'PT LINTAS UTAMA LINE')->firstOrFail();

        $this->assertSame(1, Vessel::where('customer_id', $customer->id)->count());
        $this->assertSame('ALEJANDRO', strtoupper(Vessel::where('customer_id', $customer->id)->value('name')));
    }

    #[Test]
    public function multi_vessel_owner_returns_several_ships(): void
    {
        $this->seed(\Database\Seeders\CustomerVesselSeeder::class);

        $customer = Customer::where('name', 'PT SUASA BENUA SUKSES')->firstOrFail();

        $this->assertGreaterThan(1, Vessel::where('customer_id', $customer->id)->count());
    }
}
