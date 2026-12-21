<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Item;
use App\Models\Request as RequestModel;
use App\Models\RequestItem;
use App\Models\Unit;
use App\Models\User;
use App\Models\Vessel;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Test edit line_no item:
 * - User bisa ubah nomor urut item (line_no) secara manual
 * - Edit satu item tidak mengubah line_no item lain
 * - Tambah item baru mengisi gap (nomor yang loncat/terhapus) dulu sebelum append
 * - User bisa override line_no manual saat tambah item
 */
class RequestItemLineNoEditTest extends TestCase
{
    private function admin(): User
    {
        $user = User::firstOrCreate(
            ['email' => 'lineno.admin@test'],
            ['name' => 'LineNo Admin', 'password' => bcrypt('password')]
        );
        $user->syncRoles(['super-admin']);

        return $user;
    }

    private function requestWithItems(array $lineNumbers): RequestModel
    {
        $customer = Customer::where('code', 'CUST-SEED-01')->firstOrFail();
        $vessel = Vessel::where('code', 'VES-SEED-01')->firstOrFail();
        $unit = Unit::where('code', 'PCS')->firstOrFail();
        $item = Item::where('code', 'ITEM-SEED-01')->firstOrFail();

        $request = RequestModel::create([
            'request_number' => 'PR/LINENO/' . random_int(10000, 99999),
            'customer_id' => $customer->id,
            'vessel_id' => $vessel->id,
            'pic_id' => $this->admin()->id,
            'request_date' => now()->toDateString(),
            'status' => 'draft',
            'extraction_status' => 'in_pricing',
            'version' => 1,
        ]);

        foreach ($lineNumbers as $lineNo) {
            RequestItem::create([
                'request_id' => $request->id,
                'item_id' => $item->id,
                'name_raw' => "Item Line {$lineNo}",
                'unit_id' => $unit->id,
                'quantity' => 1,
                'line_no' => $lineNo,
            ]);
        }

        return $request->fresh();
    }

    #[Test]
    public function user_can_edit_line_no_manually(): void
    {
        $user = $this->admin();
        $request = $this->requestWithItems([1, 2, 3]);
        $item2 = $request->items()->where('line_no', 2)->firstOrFail();

        // Ubah line_no dari 2 menjadi 5
        $response = $this->actingAs($user)->patchJson(
            route('requests.items.update', [$request->id, $item2->id]),
            [
                'line_no' => 5,
                'version' => $request->version,
            ]
        );

        $response->assertOk();
        $this->assertSame(5, (int) $item2->fresh()->line_no);

        // Item lain tetap tidak berubah
        $this->assertSame(1, (int) $request->items()->where('name_raw', 'Item Line 1')->first()->line_no);
        $this->assertSame(3, (int) $request->items()->where('name_raw', 'Item Line 3')->first()->line_no);
    }

    #[Test]
    public function editing_one_item_does_not_change_other_items(): void
    {
        $user = $this->admin();
        $request = $this->requestWithItems([1, 2, 3, 4]);

        $item3 = $request->items()->where('line_no', 3)->firstOrFail();
        $otherItems = $request->items()->where('line_no', '!=', 3)->get();

        // Edit item 3: ubah quantity saja, line_no tetap
        $response = $this->actingAs($user)->patchJson(
            route('requests.items.update', [$request->id, $item3->id]),
            [
                'quantity' => 99,
                'line_no' => 3,
                'version' => $request->version,
            ]
        );

        $response->assertOk();
        $this->assertSame(99.0, (float) $item3->fresh()->quantity);
        $this->assertSame(3, (int) $item3->fresh()->line_no);

        // Item lain tidak berubah line_no dan quantity
        foreach ($otherItems as $other) {
            $fresh = $other->fresh();
            $this->assertSame((int) $other->line_no, (int) $fresh->line_no, "Item {$other->id} line_no berubah");
            $this->assertSame((float) $other->quantity, (float) $fresh->quantity, "Item {$other->id} quantity berubah");
        }
    }

    #[Test]
    public function adding_item_without_line_no_fills_gap_first(): void
    {
        $user = $this->admin();
        $request = $this->requestWithItems([1, 3, 4]); // gap di nomor 2
        $unit = Unit::where('code', 'PCS')->firstOrFail();

        // Tambah item tanpa kirim line_no → backend harus isi gap di nomor 2
        $response = $this->actingAs($user)->postJson(
            route('requests.items.store', $request->id),
            [
                'name_raw' => 'Item Baru Isi Gap',
                'unit_id' => $unit->id,
                'quantity' => 1,
                'version' => $request->fresh()->version,
            ]
        );

        $response->assertRedirect();

        $newItem = $request->fresh()->items()->where('name_raw', 'Item Baru Isi Gap')->firstOrFail();
        $this->assertSame(2, (int) $newItem->line_no, 'Item baru harus mengisi gap di nomor 2');
    }

    #[Test]
    public function adding_item_with_explicit_line_no_uses_it(): void
    {
        $user = $this->admin();
        $request = $this->requestWithItems([1, 3, 4]);
        $unit = Unit::where('code', 'PCS')->firstOrFail();

        // Tambah item dengan line_no manual = 10
        $response = $this->actingAs($user)->postJson(
            route('requests.items.store', $request->id),
            [
                'name_raw' => 'Item Line 10',
                'unit_id' => $unit->id,
                'quantity' => 1,
                'line_no' => 10,
                'version' => $request->fresh()->version,
            ]
        );

        $response->assertRedirect();

        $newItem = $request->fresh()->items()->where('name_raw', 'Item Line 10')->firstOrFail();
        $this->assertSame(10, (int) $newItem->line_no);
    }

    #[Test]
    public function soft_deleted_items_do_not_count_in_gap_detection(): void
    {
        $user = $this->admin();
        $request = $this->requestWithItems([1, 2, 3]);
        $item2 = $request->items()->where('line_no', 2)->firstOrFail();

        // Soft delete item 2
        $this->actingAs($user)->deleteJson(
            route('requests.items.destroy', [$request->id, $item2->id]),
            [
                'version' => $request->fresh()->version,
                'reason' => 'Test soft delete',
            ]
        );

        $unit = Unit::where('code', 'PCS')->firstOrFail();

        // Tambah item baru tanpa line_no → harus isi gap di nomor 2 (yang sudah dihapus)
        $response = $this->actingAs($user)->postJson(
            route('requests.items.store', $request->fresh()->id),
            [
                'name_raw' => 'Item Isi Gap Soft Delete',
                'unit_id' => $unit->id,
                'quantity' => 1,
                'version' => $request->fresh()->version,
            ]
        );

        $response->assertRedirect();

        $newItem = $request->fresh()->items()->where('name_raw', 'Item Isi Gap Soft Delete')->firstOrFail();
        $this->assertSame(2, (int) $newItem->line_no, 'Item baru harus mengisi gap dari item yang di-soft-delete');
    }
}
