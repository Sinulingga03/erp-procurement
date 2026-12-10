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

class RequestMarkupTest extends TestCase
{
    private function superAdmin(): User
    {
        $user = User::firstOrCreate(
            ['email' => 'markup-admin@sillo.test'],
            ['name' => 'Markup Admin', 'password' => bcrypt('password')]
        );
        $user->syncRoles(['super-admin']);

        return $user;
    }

    private function makeRequest(User $user, string $status): RequestModel
    {
        return RequestModel::create([
            'request_number' => 'PR/MKP/'.random_int(10000, 99999),
            'customer_id' => Customer::where('code', 'CUST-SEED-01')->firstOrFail()->id,
            'vessel_id' => Vessel::where('code', 'VES-SEED-01')->firstOrFail()->id,
            'pic_id' => $user->id,
            'request_date' => now()->toDateString(),
            'status' => $status,
            'extraction_status' => $status,
            'version' => 1,
        ]);
    }

    #[Test]
    public function approved_request_supports_decimal_custom_markup_in_header_and_quotation(): void
    {
        $admin = $this->superAdmin();
        $req = $this->makeRequest($admin, 'approved');

        $item = $req->items()->create([
            'line_no' => 1,
            'name_raw' => 'Item Markup',
            'item_id' => Item::where('code', 'ITEM-SEED-01')->firstOrFail()->id,
            'unit_id' => Unit::where('code', 'PCS')->firstOrFail()->id,
            'quantity' => 1,
        ]);

        $item->priceOptions()->create([
            'kind' => 'vendor',
            'label' => 'Vendor Markup',
            'cost_price' => 100000,
            'price_includes_tax' => false,
            'is_selected' => true,
            'source' => 'manual',
        ]);

        $this->actingAs($admin)
            ->patch("/requests/{$req->id}/header", [
                'markup_pct' => 12.55,
                'version' => $req->version,
            ])
            ->assertRedirect();

        $this->assertSame('12.55', (string) $req->fresh()->markup_pct);

        $this->actingAs($admin)
            ->getJson("/requests/{$req->id}/detail")
            ->assertOk()
            ->assertJsonPath('request.markup_pct', '12.55');

        $this->actingAs($admin)
            ->get("/print/request-quotation/{$req->id}")
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Print/Quotation')
                ->where('totals.subtotal', fn ($value) => abs((float) $value - 112550.0) < 0.01)
            );
    }

    #[Test]
    public function unapproved_request_ignores_custom_markup_and_negative_markup_fails_validation(): void
    {
        $admin = $this->superAdmin();
        $req = $this->makeRequest($admin, 'in_pricing');

        $this->actingAs($admin)
            ->patch("/requests/{$req->id}/header", [
                'markup_pct' => 15.5,
                'version' => $req->version,
            ])
            ->assertRedirect();

        $this->assertNull($req->fresh()->markup_pct);

        $req->refresh();
        $this->actingAs($admin)
            ->patchJson("/requests/{$req->id}/header", [
                'markup_pct' => -5,
                'version' => $req->version,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('markup_pct');
    }
}
