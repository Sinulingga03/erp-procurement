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
 * Tambah item manual dan split sub-item harus selalu tertaut ke master Item,
 * tanpa perlu flag create_item dari frontend. Tanpa ini baris tertinggal dengan
 * item_id NULL dan hilang dari laporan master sampai `items:map-unmapped` dijalankan.
 */
class AutoMapRequestItemTest extends TestCase
{
    private function user(string $email): User
    {
        $user = User::firstOrCreate(['email' => $email], ['name' => 'Auto Map User', 'password' => bcrypt('password')]);
        $user->syncRoles(['pic-purchasing']);

        return $user;
    }

    private function request(User $user): RequestModel
    {
        return RequestModel::create([
            'request_number' => 'PR/AUTOMAP/'.random_int(10000, 99999),
            'customer_id' => Customer::where('code', 'CUST-SEED-01')->firstOrFail()->id,
            'vessel_id' => Vessel::where('code', 'VES-SEED-01')->firstOrFail()->id,
            'pic_id' => $user->id,
            'request_date' => now()->toDateString(),
            'status' => 'draft',
            'extraction_status' => 'in_pricing',
            'version' => 1,
        ]);
    }

    #[Test]
    public function adding_item_without_create_item_flag_creates_and_links_master(): void
    {
        $user = $this->user('automap.add@test');
        $request = $this->request($user);
        $unit = Unit::where('code', 'PCS')->firstOrFail();

        $name = 'Bearing Auto Map '.random_int(1000, 9999);

        $this->actingAs($user)->post(
            route('requests.items.store', $request->id),
            [
                'name_raw' => $name,
                'unit_id' => $unit->id,
                'quantity' => 2,
                'version' => $request->version,
            ]
        )->assertRedirect();

        $item = $request->fresh()->items()->latest('id')->firstOrFail();

        $this->assertNotNull($item->item_id, 'Item baru wajib tertaut master tanpa flag create_item');
        $this->assertSame($name, $item->item->name);
        $this->assertFalse((bool) $item->needs_review, 'Baris yang berhasil di-map tidak perlu review');
        $this->assertSame(1, Item::where('name', $name)->count(), 'Master item tidak boleh duplikat');
    }

    #[Test]
    public function adding_item_matching_existing_master_reuses_it(): void
    {
        $user = $this->user('automap.exact@test');
        $request = $this->request($user);
        $unit = Unit::where('code', 'PCS')->firstOrFail();

        $master = Item::firstOrCreate(
            ['code' => 'ITEM-AUTOMAP-01'],
            [
                'name' => 'Filter Solar Auto Map',
                'normalized_name' => 'filter solar auto map',
                'unit_id' => $unit->id,
            ]
        );

        $this->actingAs($user)->post(
            route('requests.items.store', $request->id),
            [
                'name_raw' => 'filter solar auto map',
                'unit_id' => $unit->id,
                'quantity' => 1,
                'version' => $request->version,
            ]
        )->assertRedirect();

        $item = $request->fresh()->items()->latest('id')->firstOrFail();

        $this->assertSame($master->id, $item->item_id, 'Nama yang sudah ada harus dipakai ulang, bukan master baru');
        $this->assertSame(1, Item::where('normalized_name', 'filter solar auto map')->count());
    }
}
