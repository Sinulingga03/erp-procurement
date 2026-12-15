<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Item;
use App\Models\Request as RequestModel;
use App\Models\Unit;
use App\Models\User;
use App\Models\Vessel;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class SplitItemTest extends TestCase
{
    #[Test]
    public function first_split_creates_sub_a_and_b_without_duplicate_a(): void
    {
        $pic = User::firstOrCreate(['email' => 'split.pic@test'], ['name' => 'Split PIC', 'password' => bcrypt('password')]);
        $pic->syncRoles(['pic-purchasing']);

        $request = RequestModel::create([
            'request_number' => 'PR/SPLIT/'.random_int(10000, 99999),
            'customer_id' => Customer::where('code', 'CUST-SEED-01')->firstOrFail()->id,
            'vessel_id' => Vessel::where('code', 'VES-SEED-01')->firstOrFail()->id,
            'pic_id' => $pic->id,
            'request_date' => now()->toDateString(),
            'status' => 'draft',
            'extraction_status' => 'in_pricing',
            'version' => 1,
        ]);

        $item = $request->items()->create([
            'line_no' => 1,
            'name_raw' => 'Barang Split',
            'item_id' => Item::where('code', 'ITEM-SEED-01')->firstOrFail()->id,
            'unit_id' => Unit::where('code', 'PCS')->firstOrFail()->id,
            'quantity' => 1,
        ]);

        $resp1 = $this->actingAs($pic)
            ->postJson("/requests/{$request->id}/items/{$item->id}/split", ['version' => 1])
            ->assertOk();

        $this->assertSame('A', $item->fresh()->sub_line);
        $this->assertSame('B', $resp1->json('item.sub_line'));

        $resp2 = $this->actingAs($pic)
            ->postJson("/requests/{$request->id}/items/{$item->id}/split", ['version' => $resp1->json('version')])
            ->assertOk();

        $this->assertSame('C', $resp2->json('item.sub_line'));
    }
}
