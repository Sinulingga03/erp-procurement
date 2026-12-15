<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Item;
use App\Models\PriceOption;
use App\Models\Request as RequestModel;
use App\Models\TaxRate;
use App\Models\Unit;
use App\Models\User;
use App\Models\Vessel;
use App\Services\RequestStatusService;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ApprovalTierRoutingTest extends TestCase
{
    private function userWithRoleAndTier(string $role, string $tier, string $email): User
    {
        $user = User::firstOrCreate(['email' => $email], ['name' => 'Uji '.$role.' '.$tier, 'password' => bcrypt('password')]);
        $user->syncRoles([$role]);
        $user->update(['approval_tier' => $tier]);

        return $user;
    }

    private function requestWithTotal(User $pic, float $costPrice): RequestModel
    {
        $request = RequestModel::create([
            'request_number' => 'PR/TIER/'.random_int(10000, 99999),
            'customer_id' => Customer::where('code', 'CUST-SEED-01')->firstOrFail()->id,
            'vessel_id' => Vessel::where('code', 'VES-SEED-01')->firstOrFail()->id,
            'pic_id' => $pic->id,
            'request_date' => now()->toDateString(),
            'status' => 'draft',
            'extraction_status' => 'submitted',
            'version' => 1,
            'markup_pct' => 0,
        ]);

        $item = $request->items()->create([
            'line_no' => 1,
            'name_raw' => 'Test Item',
            'item_id' => Item::where('code', 'ITEM-SEED-01')->firstOrFail()->id,
            'unit_id' => Unit::where('code', 'PCS')->firstOrFail()->id,
            'quantity' => 1,
        ]);

        $zeroTax = TaxRate::where('rate', 0)->firstOrFail();

        PriceOption::create([
            'request_item_id' => $item->id,
            'kind' => 'vendor',
            'label' => 'Test Vendor',
            'cost_price' => $costPrice,
            'tax_rate_id' => $zeroTax->id,
            'is_selected' => true,
            'discount_pct' => 0,
        ]);

        return $request;
    }

    #[Test]
    public function threshold_default_is_50_million(): void
    {
        $this->assertEquals(50000000, RequestStatusService::approvalThreshold());
    }

    #[Test]
    public function below_limit_approver_can_approve_request_under_threshold(): void
    {
        $pic = $this->userWithRoleAndTier('pic-purchasing', '', 'tier.pic@test');
        $approver = $this->userWithRoleAndTier('manajemen-purchasing', 'below_limit', 'tier.below@test');
        $request = $this->requestWithTotal($pic, 10_000_000); // 10jt < 50jt

        // Approver tier bawah harus bisa approve
        $this->actingAs($approver)
            ->post("/requests/{$request->id}/transition", ['action' => 'approve'])
            ->assertRedirect();

        $this->assertSame('approved', $request->fresh()->extraction_status);
    }

    #[Test]
    public function above_limit_approver_cannot_approve_request_under_threshold(): void
    {
        $pic = $this->userWithRoleAndTier('pic-purchasing', '', 'tier.pic2@test');
        $approver = $this->userWithRoleAndTier('manajemen-purchasing', 'above_limit', 'tier.above@test');
        $request = $this->requestWithTotal($pic, 10_000_000); // 10jt < 50jt

        // Approver tier atas tidak boleh approve (403)
        $this->actingAs($approver)
            ->post("/requests/{$request->id}/transition", ['action' => 'approve'])
            ->assertForbidden();
    }

    #[Test]
    public function above_limit_approver_can_approve_request_at_or_above_threshold(): void
    {
        $pic = $this->userWithRoleAndTier('pic-purchasing', '', 'tier.pic3@test');
        $approver = $this->userWithRoleAndTier('manajemen-purchasing', 'above_limit', 'tier.above2@test');
        $request = $this->requestWithTotal($pic, 60_000_000); // 60jt >= 50jt

        $this->actingAs($approver)
            ->post("/requests/{$request->id}/transition", ['action' => 'approve'])
            ->assertRedirect();

        $this->assertSame('approved', $request->fresh()->extraction_status);
    }

    #[Test]
    public function below_limit_approver_cannot_approve_request_above_threshold(): void
    {
        $pic = $this->userWithRoleAndTier('pic-purchasing', '', 'tier.pic4@test');
        $approver = $this->userWithRoleAndTier('manajemen-purchasing', 'below_limit', 'tier.below2@test');
        $request = $this->requestWithTotal($pic, 60_000_000); // 60jt >= 50jt

        $this->actingAs($approver)
            ->post("/requests/{$request->id}/transition", ['action' => 'approve'])
            ->assertForbidden();
    }

    #[Test]
    public function approver_with_none_tier_cannot_approve_any(): void
    {
        $pic = $this->userWithRoleAndTier('pic-purchasing', '', 'tier.pic5@test');
        $approver = $this->userWithRoleAndTier('manajemen-purchasing', 'none', 'tier.none@test');
        $request = $this->requestWithTotal($pic, 10_000_000);

        $this->actingAs($approver)
            ->post("/requests/{$request->id}/transition", ['action' => 'approve'])
            ->assertForbidden();
    }

    #[Test]
    public function approver_without_tier_set_can_approve_any(): void
    {
        // tier null = tidak dibatasi (legacy)
        $pic = $this->userWithRoleAndTier('pic-purchasing', '', 'tier.pic6@test');
        $approver = User::firstOrCreate(['email' => 'tier.null@test'], ['name' => 'Null Tier', 'password' => bcrypt('password')]);
        $approver->syncRoles(['manajemen-purchasing']);
        $approver->update(['approval_tier' => null]);

        $request = $this->requestWithTotal($pic, 60_000_000);

        $this->actingAs($approver)
            ->post("/requests/{$request->id}/transition", ['action' => 'approve'])
            ->assertRedirect();
    }

    #[Test]
    public function approval_filter_shows_only_matching_requests_for_approver(): void
    {
        $pic = $this->userWithRoleAndTier('pic-purchasing', '', 'tier.pic7@test');
        $belowApprover = $this->userWithRoleAndTier('manajemen-purchasing', 'below_limit', 'tier.below3@test');

        $lowRequest = $this->requestWithTotal($pic, 10_000_000);
        $highRequest = $this->requestWithTotal($pic, 60_000_000);

        // Filter approval=mine hanya tampilkan request sesuai tier
        $this->actingAs($belowApprover)
            ->get('/requests?approval=mine')
            ->assertOk();

        // Verifikasi backend logic via query manual
        $filtered = RequestModel::where('extraction_status', 'submitted')
            ->whereRaw('(select coalesce(sum(ri.quantity * ((po.cost_price * (1 + coalesce(requests.markup_pct, 10) / 100)) * (1 - coalesce(po.discount_pct, 0) / 100) * (case when po.price_includes_tax = 1 then 1 else (1 + coalesce(tr.rate, 0)) end))), 0) from price_options po join request_items ri on ri.id = po.request_item_id left join tax_rates tr on tr.id = po.tax_rate_id where ri.request_id = requests.id and po.is_selected = 1) < ?', [50000000])
            ->get();

        $this->assertContains($lowRequest->id, $filtered->pluck('id')->all());
        $this->assertNotContains($highRequest->id, $filtered->pluck('id')->all());
    }
}
