<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Request as RequestModel;
use App\Models\RequestItem;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class BulkAssignItemPicTest extends TestCase
{
    use RefreshDatabase;

    private function makeRequest(int $itemCount = 5): array
    {
        $admin = User::factory()->create(['email_verified_at' => now()]);
        $admin->syncRoles(['super-admin']);

        $pic1 = User::factory()->create(['name' => 'PIC Alpha', 'email_verified_at' => now()]);
        $pic1->syncRoles(['pic-purchasing']);

        $pic2 = User::factory()->create(['name' => 'PIC Beta', 'email_verified_at' => now()]);
        $pic2->syncRoles(['pic-purchasing']);

        $customer = Customer::create([
            'code' => 'CUST-BULK-01',
            'name' => 'PT Bulk Assign Test',
            'is_active' => true,
        ]);

        $request = RequestModel::create([
            'request_number' => 'REQ-BULK-001',
            'customer_id' => $customer->id,
            'pic_id' => $admin->id,
            'request_date' => now()->toDateString(),
            'status' => 'draft',
            'extraction_status' => 'in_pricing',
            'version' => 1,
        ]);

        $unit = Unit::where('code', 'PCS')->firstOrFail();
        $items = [];
        for ($i = 1; $i <= $itemCount; $i++) {
            $items[] = RequestItem::create([
                'request_id' => $request->id,
                'line_no' => $i,
                'name_raw' => "Item Test {$i}",
                'unit_id' => $unit->id,
                'quantity' => 1,
                'version' => 1,
            ]);
        }

        return [$admin, $pic1, $pic2, $request, $items];
    }

    #[Test]
    public function admin_can_bulk_assign_pic_to_line_range(): void
    {
        [$admin, $pic1, $pic2, $request, $items] = $this->makeRequest(10);

        $this->assertNull($items[0]->pic_id);
        $this->assertNull($items[4]->pic_id);

        $response = $this->actingAs($admin)->postJson(
            route('requests.items.assign-pic', $request->id),
            [
                'pic_id' => $pic1->id,
                'line_from' => 1,
                'line_to' => 5,
                'version' => 1,
            ]
        );

        $response->assertOk()->assertJson(['ok' => true, 'version' => 2]);

        foreach (range(0, 4) as $idx) {
            $items[$idx]->refresh();
            $this->assertSame($pic1->id, $items[$idx]->pic_id);
        }

        foreach (range(5, 9) as $idx) {
            $items[$idx]->refresh();
            $this->assertNull($items[$idx]->pic_id);
        }

        $request->refresh();
        $this->assertSame(2, $request->version);
    }

    #[Test]
    public function bulk_assign_rejects_inverted_range(): void
    {
        [$admin, $pic1, , $request] = $this->makeRequest(10);

        $response = $this->actingAs($admin)->postJson(
            route('requests.items.assign-pic', $request->id),
            [
                'pic_id' => $pic1->id,
                'line_from' => 10,
                'line_to' => 5,
                'version' => 1,
            ]
        );

        $response->assertStatus(422);
    }

    #[Test]
    public function bulk_assign_requires_change_owner_permission(): void
    {
        [$admin, $pic1, , $request] = $this->makeRequest(5);

        $guest = User::factory()->create(['email_verified_at' => now()]);
        $guest->syncRoles(['pic-purchasing']);

        $response = $this->actingAs($guest)->postJson(
            route('requests.items.assign-pic', $request->id),
            [
                'pic_id' => $pic1->id,
                'line_from' => 1,
                'line_to' => 3,
                'version' => 1,
            ]
        );

        $response->assertForbidden();
    }

    #[Test]
    public function bulk_assign_enforces_optimistic_lock(): void
    {
        [$admin, $pic1, , $request] = $this->makeRequest(5);

        $response = $this->actingAs($admin)->postJson(
            route('requests.items.assign-pic', $request->id),
            [
                'pic_id' => $pic1->id,
                'line_from' => 1,
                'line_to' => 3,
                'version' => 999,
            ]
        );

        $response->assertStatus(422)->assertJsonValidationErrors('version');
    }

    #[Test]
    public function request_detail_includes_pic_per_item(): void
    {
        [$admin, $pic1, $pic2, $request, $items] = $this->makeRequest(5);

        $items[0]->update(['pic_id' => $pic1->id]);
        $items[1]->update(['pic_id' => $pic1->id]);
        $items[2]->update(['pic_id' => $pic2->id]);

        $response = $this->actingAs($admin)->getJson(route('requests.detail', $request->id));

        $response->assertOk();
        $data = $response->json('request.items');

        $this->assertSame($pic1->id, $data[0]['pic_id']);
        $this->assertSame('PIC Alpha', $data[0]['pic']['name']);
        $this->assertSame($pic1->id, $data[1]['pic_id']);
        $this->assertSame($pic2->id, $data[2]['pic_id']);
        $this->assertSame('PIC Beta', $data[2]['pic']['name']);
        $this->assertNull($data[3]['pic_id']);
        $this->assertNull($data[3]['pic']);
    }
}
