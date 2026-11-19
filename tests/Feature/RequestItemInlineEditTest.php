<?php

namespace Tests\Feature;

use App\Models\PriceOption;
use App\Models\Request as RequestModel;
use App\Models\User;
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
    private function admin(): User
    {
        $user = User::firstOrCreate(
            ['email' => 'inline-admin@sillo.test'],
            ['name' => 'Uji Inline', 'password' => bcrypt('password')],
        );
        $user->syncRoles(['super-admin']);

        return $user;
    }

    #[Test]
    public function partial_update_qty_menolak_versi_basi_tanpa_menulis(): void
    {
        $req = RequestModel::has('items')->firstOrFail();
        $item = $req->items()->firstOrFail();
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
        $option = PriceOption::query()
            ->whereHas('requestItem')
            ->firstOrFail();
        $req = $option->requestItem->request;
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
