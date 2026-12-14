<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Item;
use App\Models\PriceOption;
use App\Models\Request as RequestModel;
use App\Models\RequestItem;
use App\Models\Unit;
use App\Models\User;
use App\Models\Vendor;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Inline edit pada baris item (qty, satuan, harga) memakai endpoint PATCH
 * yang sudah ada + endpoint update opsi harga yang baru.
 * Test ini read-only: memakai versi basi agar request ditolak 422
 * (membuktikan route + validasi jalan) tanpa mengubah data dev.
 */
class RequestItemInlineEditTest extends TestCase
{
    protected function admin(): User
    {
        $user = User::firstOrCreate(
            ['email' => 'inline-admin@sillo.test'],
            ['name' => 'Uji Inline', 'password' => bcrypt('password')],
        );
        $user->syncRoles(['super-admin']);

        return $user;
    }

    protected function createRequestWithItem(): array
    {
        $customer = Customer::where('code', 'CUST-SEED-01')->firstOrFail();
        $item = Item::where('code', 'ITEM-SEED-01')->firstOrFail();
        $unit = Unit::where('code', 'PCS')->firstOrFail();
        $vendor = Vendor::firstOrCreate(
            ['code' => 'VEND-SEED-01'],
            ['name' => 'Vendor Test', 'is_active' => true]
        );

        $req = RequestModel::create([
            'request_number'    => 'PR/INLINE/' . random_int(10000, 99999),
            'customer_id'       => $customer->id,
            'vessel_id'         => null,
            'pic_id'            => $this->admin()->id,
            'request_date'      => now()->toDateString(),
            'status'            => 'in_pricing',
            'extraction_status' => 'in_pricing',
            'version'           => 1,
        ]);

        $reqItem = RequestItem::create([
            'request_id' => $req->id,
            'item_id'    => $item->id,
            'name_raw'   => 'Test Item',
            'spec'       => null,
            'unit_id'    => $unit->id,
            'quantity'   => 10,
            'line_no'    => 1,
            'needs_review' => false,
            'version'    => 1,
        ]);

        $option = PriceOption::create([
            'request_item_id' => $reqItem->id,
            'kind'            => 'vendor',
            'label'           => 'Test Option',
            'vendor_id'       => $vendor->id,
            'brand'           => 'Test Brand',
            'cost_price'      => 100000,
            'price_includes_tax' => false,
            'tax_rate_id'     => null,
            'lead_time_days'  => 7,
            'valid_until'     => now()->addDays(30)->toDateString(),
            'note'            => null,
            'source'          => 'manual',
            'is_selected'     => true,
            'created_by'      => $this->admin()->id,
        ]);

        return [$req, $reqItem, $option];
    }

    #[Test]
    public function partial_update_qty_menolak_versi_basi_tanpa_menulis(): void
    {
        [$req, $item] = $this->createRequestWithItem();
        $stale = (int) $req->version + 1000;

        $response = $this->actingAs($this->admin())
            ->patchJson("/requests/{$req->id}/items/{$item->id}", [
                'quantity' => $item->quantity,
                'version'  => $stale,
            ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors('version');
        $this->assertSame((int) $req->version, (int) $req->fresh()->version);
    }

    #[Test]
    public function update_opsi_harga_menolak_versi_basi_tanpa_menulis(): void
    {
        [$req, $reqItem, $option] = $this->createRequestWithItem();
        $before = $option->cost_price;

        $response = $this->actingAs($this->admin())
            ->patchJson("/requests/{$req->id}/price-options/{$option->id}", [
                'cost_price' => $before * 2,
                'version'    => (int) $req->version + 1000,
            ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors('version');
        $this->assertSame((string) $before, (string) $option->fresh()->cost_price);
    }
}
