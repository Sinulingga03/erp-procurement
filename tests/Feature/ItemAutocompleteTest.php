<?php

namespace Tests\Feature;

use App\Models\Item;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ItemAutocompleteTest extends TestCase
{
    use RefreshDatabase;

    private function adminUser(): User
    {
        $user = User::factory()->create(['email_verified_at' => now()]);
        $user->syncRoles(['admin-procurement']);

        return $user;
    }

    private function defaultUnitId(): int
    {
        return Unit::where('code', 'PCS')->firstOrFail()->id;
    }

    #[Test]
    public function search_items_returns_matching_items_by_name(): void
    {
        $admin = $this->adminUser();
        $unitId = $this->defaultUnitId();

        Item::create(['name' => 'MARINE GLASS LEVEL GAUGE', 'code' => 'ITM-001', 'unit_id' => $unitId, 'is_active' => true]);
        Item::create(['name' => 'MARINE OIL FILTER', 'code' => 'ITM-002', 'unit_id' => $unitId, 'is_active' => true]);
        Item::create(['name' => 'BEARING ASSEMBLY', 'code' => 'ITM-003', 'unit_id' => $unitId, 'is_active' => true]);

        $response = $this->actingAs($admin)
            ->get(route('requests.search-items', ['q' => 'marine', 'limit' => 20]))
            ->assertOk()
            ->assertJsonStructure(['data']);

        $data = $response->json('data');
        $this->assertCount(2, $data);
        $this->assertStringContainsString('MARINE', $data[0]['name']);
        $this->assertStringContainsString('MARINE', $data[1]['name']);
    }

    #[Test]
    public function search_items_respects_limit_parameter(): void
    {
        $admin = $this->adminUser();
        $unitId = $this->defaultUnitId();

        for ($i = 1; $i <= 30; $i++) {
            Item::create(['name' => "TEST ITEM {$i}", 'code' => "ITM-{$i}", 'unit_id' => $unitId, 'is_active' => true]);
        }

        $response = $this->actingAs($admin)
            ->get(route('requests.search-items', ['q' => 'test', 'limit' => 5]))
            ->assertOk();

        $data = $response->json('data');
        $this->assertCount(5, $data);
    }

    #[Test]
    public function search_items_returns_empty_when_no_match(): void
    {
        $admin = $this->adminUser();
        $unitId = $this->defaultUnitId();

        Item::create(['name' => 'MARINE GLASS LEVEL GAUGE', 'code' => 'ITM-001', 'unit_id' => $unitId, 'is_active' => true]);

        $response = $this->actingAs($admin)
            ->get(route('requests.search-items', ['q' => 'xyz999', 'limit' => 20]))
            ->assertOk();

        $data = $response->json('data');
        $this->assertEmpty($data);
    }

    #[Test]
    public function search_items_requires_authentication(): void
    {
        $this->get(route('requests.search-items', ['q' => 'test']))
            ->assertRedirect(route('login'));
    }

    #[Test]
    public function search_items_case_insensitive_match(): void
    {
        $admin = $this->adminUser();
        $unitId = $this->defaultUnitId();

        Item::create(['name' => 'Marine Glass Level Gauge', 'code' => 'ITM-001', 'unit_id' => $unitId, 'is_active' => true]);

        $response = $this->actingAs($admin)
            ->get(route('requests.search-items', ['q' => 'MARINE', 'limit' => 20]))
            ->assertOk();

        $data = $response->json('data');
        $this->assertCount(1, $data);
        $this->assertEquals('Marine Glass Level Gauge', $data[0]['name']);
    }

    #[Test]
    public function search_items_includes_code_and_unit_in_response(): void
    {
        $admin = $this->adminUser();
        $unitId = $this->defaultUnitId();

        $item = Item::create(['name' => 'MARINE GAUGE', 'code' => 'ITM-123', 'unit_id' => $unitId, 'is_active' => true]);

        $response = $this->actingAs($admin)
            ->get(route('requests.search-items', ['q' => 'marine', 'limit' => 20]))
            ->assertOk();

        $data = $response->json('data');
        $this->assertCount(1, $data);
        $this->assertEquals('ITM-123', $data[0]['code']);
        $this->assertArrayHasKey('unit_id', $data[0]);
        $this->assertEquals($item->unit_id, $data[0]['unit_id']);
    }
}
