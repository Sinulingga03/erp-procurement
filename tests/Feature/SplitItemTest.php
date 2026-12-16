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

    #[Test]
    public function split_of_unmapped_item_links_parent_and_copy_to_master(): void
    {
        $pic = User::firstOrCreate(['email' => 'split.unmapped@test'], ['name' => 'Split Unmapped', 'password' => bcrypt('password')]);
        $pic->syncRoles(['pic-purchasing']);

        $request = RequestModel::create([
            'request_number' => 'PR/SPLITU/'.random_int(10000, 99999),
            'customer_id' => Customer::where('code', 'CUST-SEED-01')->firstOrFail()->id,
            'vessel_id' => Vessel::where('code', 'VES-SEED-01')->firstOrFail()->id,
            'pic_id' => $pic->id,
            'request_date' => now()->toDateString(),
            'status' => 'draft',
            'extraction_status' => 'in_pricing',
            'version' => 1,
        ]);

        // Baris lama tanpa master (mis. hasil input manual sebelum auto-map).
        $item = $request->items()->create([
            'line_no' => 1,
            'name_raw' => 'Gasket Split Unmapped '.random_int(1000, 9999),
            'item_id' => null,
            'unit_id' => Unit::where('code', 'PCS')->firstOrFail()->id,
            'quantity' => 1,
            'needs_review' => true,
        ]);

        $resp = $this->actingAs($pic)
            ->postJson("/requests/{$request->id}/items/{$item->id}/split", ['version' => 1])
            ->assertOk();

        $itemFresh = $item->fresh();
        $this->assertNotNull($itemFresh->item_id, 'Baris induk harus tertaut master setelah split');

        $copy = RequestModel::find($request->id)->items()
            ->where('sub_line', $resp->json('item.sub_line'))
            ->firstOrFail();
        $this->assertSame($itemFresh->item_id, $copy->item_id, 'Salinan split harus mewarisi master yang sama');
        $this->assertNotNull(Item::find($copy->item_id));
    }
}
