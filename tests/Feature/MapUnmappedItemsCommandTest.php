<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Item;
use App\Models\Request as RequestModel;
use App\Models\RequestItem;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class MapUnmappedItemsCommandTest extends TestCase
{
    use RefreshDatabase;

    private function makeRequestItems(array $names): array
    {
        $user = User::factory()->create(['email_verified_at' => now()]);
        $user->syncRoles(['super-admin']);

        $customer = Customer::create([
            'code' => 'CUST-MAP-01',
            'name' => 'PT Customer Mapping Test',
            'is_active' => true,
        ]);

        $request = RequestModel::create([
            'request_number' => 'REQ-MAP-001',
            'customer_id' => $customer->id,
            'pic_id' => $user->id,
            'request_date' => now()->toDateString(),
            'status' => 'draft',
            'extraction_status' => 'in_pricing',
            'version' => 1,
        ]);

        $unit = Unit::where('code', 'PCS')->firstOrFail();

        $items = [];
        foreach ($names as $i => $name) {
            $items[] = RequestItem::create([
                'request_id' => $request->id,
                'line_no' => $i + 1,
                'name_raw' => $name,
                'unit_id' => $unit->id,
                'quantity' => 1,
                'version' => 1,
            ]);
        }

        return [$request, $items, $unit];
    }

    #[Test]
    public function command_maps_unmapped_items_to_existing_master_by_exact_name(): void
    {
        $unit = Unit::where('code', 'PCS')->firstOrFail();
        $master = Item::create([
            'code' => 'ITM-MAP-001',
            'name' => 'Filter Solar FF-5052',
            'unit_id' => $unit->id,
            'is_active' => true,
        ]);

        [, $items] = $this->makeRequestItems(['Filter  Solar FF5052']);

        $this->assertNull($items[0]->item_id);
        $initialCount = Item::count();

        $this->artisan('items:map-unmapped')->assertSuccessful();

        $items[0]->refresh();
        $this->assertSame($master->id, $items[0]->item_id);
        $this->assertSame($initialCount, Item::count());
    }

    #[Test]
    public function command_creates_master_item_when_no_match_exists(): void
    {
        [$request, $items, $unit] = $this->makeRequestItems(['Gasket Karet Manifold Marine']);

        $initialCount = Item::count();

        $this->artisan('items:map-unmapped')->assertSuccessful();

        $items[0]->refresh();
        $this->assertNotNull($items[0]->item_id);

        $created = Item::findOrFail($items[0]->item_id);
        $this->assertSame('Gasket Karet Manifold Marine', $created->name);
        $this->assertSame($unit->id, $created->unit_id);
        $this->assertStringStartsWith('ITM-', $created->code);
        $this->assertSame($initialCount + 1, Item::count());
    }

    #[Test]
    public function dry_run_does_not_modify_anything(): void
    {
        [, $items] = $this->makeRequestItems(['Gasket Karet Manifold Marine']);

        $initialCount = Item::count();

        $this->artisan('items:map-unmapped', ['--dry-run' => true])->assertSuccessful();

        $items[0]->refresh();
        $this->assertNull($items[0]->item_id);
        $this->assertSame($initialCount, Item::count());
    }

    #[Test]
    public function command_reports_when_nothing_left_to_map(): void
    {
        $unit = Unit::where('code', 'PCS')->firstOrFail();
        $master = Item::create([
            'code' => 'ITM-MAP-002',
            'name' => 'Filter Oli',
            'unit_id' => $unit->id,
            'is_active' => true,
        ]);

        [, $items] = $this->makeRequestItems(['Filter Oli']);
        $items[0]->update(['item_id' => $master->id]);

        $this->artisan('items:map-unmapped')
            ->expectsOutputToContain('Semua request items sudah ter-map')
            ->assertSuccessful();
    }
}
