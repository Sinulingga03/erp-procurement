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

/**
 * Inline edit nama item yang sudah tertaut master harus:
 * - memperbarui nama master item (bukan membuat master baru / memutus tautan)
 * - tetap mempertahankan item_id pada request item
 */
class InlineItemRenameTest extends TestCase
{
    private function user(): User
    {
        $user = User::firstOrCreate(
            ['email' => 'inline.rename@test'],
            ['name' => 'Inline Rename User', 'password' => bcrypt('password')]
        );
        $user->syncRoles(['finance-admin']);

        return $user;
    }

    private function requestWithLinkedItem(User $user): array
    {
        $customer = Customer::where('code', 'CUST-SEED-01')->firstOrFail();
        $vessel = Vessel::where('code', 'VES-SEED-01')->firstOrFail();
        $unit = Unit::where('code', 'PCS')->firstOrFail();

        $master = Item::firstOrCreate(
            ['code' => 'ITEM-RENAME-01'],
            ['name' => 'Nama Master Awal', 'unit_id' => $unit->id, 'normalized_name' => 'nama master awal']
        );

        $request = RequestModel::create([
            'request_number' => 'PR/RENAME/'.random_int(10000, 99999),
            'customer_id' => $customer->id,
            'vessel_id' => $vessel->id,
            'pic_id' => $user->id,
            'request_date' => now()->toDateString(),
            'status' => 'draft',
            'extraction_status' => 'in_pricing',
            'version' => 1,
        ]);

        $item = $request->items()->create([
            'line_no' => 1,
            'name_raw' => 'Nama Master Awal',
            'item_id' => $master->id,
            'unit_id' => $unit->id,
            'quantity' => 1,
        ]);

        return [$request->fresh(), $item->fresh(), $master->fresh()];
    }

    #[Test]
    public function inline_rename_of_linked_item_updates_master_name(): void
    {
        $user = $this->user();
        [$request, $item, $master] = $this->requestWithLinkedItem($user);

        $response = $this->actingAs($user)->patchJson(
            route('requests.items.update', [$request->id, $item->id]),
            [
                'name_raw' => 'Nama Master Baru',
                'item_id' => $master->id,
                'version' => $request->version,
            ]
        );

        $response->assertOk();

        $this->assertSame('Nama Master Baru', $master->fresh()->name);
        $this->assertSame($master->id, $item->fresh()->item_id, 'Tautan master tidak boleh terlepas');

        $this->assertSame(
            1,
            Item::where('normalized_name', 'nama master baru')->count(),
            'Rename tidak boleh membuat master item duplikat'
        );
    }

    #[Test]
    public function inline_rename_sends_item_id_and_keeps_link(): void
    {
        $user = $this->user();
        [$request, $item, $master] = $this->requestWithLinkedItem($user);

        // Payload persis seperti frontend inline edit item tertaut.
        $response = $this->actingAs($user)->patchJson(
            route('requests.items.update', [$request->id, $item->id]),
            [
                'name_raw' => 'Nama Master Kedua',
                'item_id' => $item->item_id,
                'version' => $request->version,
            ]
        );

        $response->assertOk();
        $response->assertJsonMissingPath('created_item');

        $this->assertSame('Nama Master Kedua', $master->fresh()->name);
        $this->assertSame(1, Item::where('name', 'Nama Master Kedua')->count());
    }

    #[Test]
    public function inline_rename_subitem_detaches_from_master_and_links_to_new_master(): void
    {
        $user = $this->user();
        [$request, $item, $master] = $this->requestWithLinkedItem($user);

        // Ubah item utama jadi sub-item A
        $item->sub_line = 'A';
        $item->save();

        // Rename sub-item — sebelumnya dilepas master (item_id null).
        // Sekarang: sub-item dengan nama baru harus tertaut ke master baru.
        $response = $this->actingAs($user)->patchJson(
            route('requests.items.update', [$request->id, $item->id]),
            [
                'name_raw' => 'Sub-Item A Baru',
                'item_id' => $item->item_id,
                'version' => $request->version,
            ]
        );

        $response->assertOk();

        // Master lama tidak berubah
        $this->assertSame('Nama Master Awal', $master->fresh()->name);

        // Sub-item sekarang tertaut ke master baru bernama "Sub-Item A Baru"
        $itemFresh = $item->fresh();
        $this->assertNotNull($itemFresh->item_id, 'Sub-item wajib tertaut master baru');
        $this->assertSame('Sub-Item A Baru', $itemFresh->item->name);
        $this->assertSame('Sub-Item A Baru', $itemFresh->name_raw);

        // Master lama masih satu (tidak dihapus)
        $this->assertSame(1, Item::where('name', 'Nama Master Awal')->count());
    }
}
