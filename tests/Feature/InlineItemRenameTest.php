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
 * Edit nama item per baris harus terisolasi:
 * - hanya baris yang diedit yang berubah / pindah tautan master
 * - master item lama TIDAK di-rename (baris lain yang memakai master sama tetap utuh)
 * - nama baru dicocokkan ke master yang ada, atau dibuat master baru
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

    private function requestWithLinkedItem(User $user, int $itemCount = 1): array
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

        $items = [];
        for ($i = 1; $i <= $itemCount; $i++) {
            $items[] = $request->items()->create([
                'line_no' => $i,
                'name_raw' => 'Nama Master Awal',
                'item_id' => $master->id,
                'unit_id' => $unit->id,
                'quantity' => 1,
            ]);
        }

        return [$request->fresh(), $items[0]->fresh(), $master->fresh(), $request, $items];
    }

    #[Test]
    public function inline_rename_of_linked_item_only_changes_edited_row_and_keeps_master(): void
    {
        $user = $this->user();
        [$request, $item, $master] = $this->requestWithLinkedItem($user);

        $response = $this->actingAs($user)->patchJson(
            route('requests.items.update', [$request->id, $item->id]),
            [
                'name_raw' => 'Nama Baris Baru',
                'item_id' => $master->id,
                'version' => $request->version,
            ]
        );

        $response->assertOk();

        // Master lama tidak boleh di-rename
        $this->assertSame('Nama Master Awal', $master->fresh()->name);

        // Baris yang diedit sekarang tertaut ke master baru bernama baru
        $itemFresh = $item->fresh();
        $this->assertNotSame($master->id, $itemFresh->item_id, 'Baris yang diedit harus pindah dari master lama');
        $this->assertSame('Nama Baris Baru', $itemFresh->item->name);
        $this->assertSame('Nama Baris Baru', $itemFresh->name_raw);
        $this->assertSame(1, Item::where('name', 'Nama Baris Baru')->count());
    }

    #[Test]
    public function inline_rename_isolates_other_rows_using_same_master(): void
    {
        $user = $this->user();
        [$request, $item1, $master, , $items] = $this->requestWithLinkedItem($user, 2);
        $item2 = $items[1]->fresh();

        // Kedua baris memakai master yang sama
        $this->assertSame($master->id, $item1->item_id);
        $this->assertSame($master->id, $item2->item_id);

        $response = $this->actingAs($user)->patchJson(
            route('requests.items.update', [$request->id, $item1->id]),
            [
                'name_raw' => 'Nama Baris Satu Baru',
                'item_id' => $master->id,
                'version' => $request->version,
            ]
        );

        $response->assertOk();

        // Baris yang diedit berubah
        $this->assertSame('Nama Baris Satu Baru', $item1->fresh()->item->name);

        // Baris lain TIDAK berubah, tetap tertaut master lama dengan nama lama
        $this->assertSame($master->id, $item2->fresh()->item_id);
        $this->assertSame('Nama Master Awal', $item2->fresh()->item->name);
        $this->assertSame('Nama Master Awal', $master->fresh()->name);
    }

    #[Test]
    public function inline_rename_to_existing_master_relinks_only_that_row(): void
    {
        $user = $this->user();
        $customer = Customer::where('code', 'CUST-SEED-01')->firstOrFail();
        $unit = Unit::where('code', 'PCS')->firstOrFail();
        [$request, $item, $master] = $this->requestWithLinkedItem($user);

        $otherMaster = Item::firstOrCreate(
            ['code' => 'ITEM-RENAME-OTHER'],
            ['name' => 'Master Lain', 'unit_id' => $unit->id, 'normalized_name' => 'master lain']
        );

        $response = $this->actingAs($user)->patchJson(
            route('requests.items.update', [$request->id, $item->id]),
            [
                'name_raw' => 'Master Lain',
                'version' => $request->version,
            ]
        );

        $response->assertOk();
        $this->assertSame($otherMaster->id, $item->fresh()->item_id);
        $this->assertSame('Master Lain', $item->fresh()->item->name);
        // Master lama tetap utuh
        $this->assertSame('Nama Master Awal', $master->fresh()->name);
    }

    #[Test]
    public function inline_rename_subitem_links_to_new_master_without_touching_old_master(): void
    {
        $user = $this->user();
        [$request, $item, $master] = $this->requestWithLinkedItem($user);

        $item->sub_line = 'A';
        $item->save();

        $response = $this->actingAs($user)->patchJson(
            route('requests.items.update', [$request->id, $item->id]),
            [
                'name_raw' => 'Sub-Item A Baru',
                'item_id' => $item->item_id,
                'version' => $request->version,
            ]
        );

        $response->assertOk();

        $this->assertSame('Nama Master Awal', $master->fresh()->name);

        $itemFresh = $item->fresh();
        $this->assertNotNull($itemFresh->item_id, 'Sub-item wajib tertaut master baru');
        $this->assertSame('Sub-Item A Baru', $itemFresh->item->name);
        $this->assertSame('Sub-Item A Baru', $itemFresh->name_raw);
        $this->assertSame(1, Item::where('name', 'Nama Master Awal')->count());
    }
}
