<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Item;
use App\Models\Request as RequestModel;
use App\Models\TaxRate;
use App\Models\Unit;
use App\Models\User;
use App\Models\Vessel;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** Cetak Quotation A4 untuk request yang harganya sudah disetujui. */
class ApprovedQuotationPrintTest extends TestCase
{
    private function pic(): User
    {
        $user = User::firstOrCreate(['email' => 'quo.pic@sillo.test'], ['name' => 'PIC Quotation', 'password' => bcrypt('password')]);
        $user->syncRoles(['pic-purchasing']);

        return $user;
    }

    private function makeRequest(User $pic, string $status): RequestModel
    {
        return RequestModel::create([
            'request_number'    => 'PR/QUO/' . random_int(10000, 99999),
            'customer_id'       => Customer::where('code', 'CUST-SEED-01')->firstOrFail()->id,
            'vessel_id'         => Vessel::where('code', 'VES-SEED-01')->firstOrFail()->id,
            'pic_id'            => $pic->id,
            'request_date'      => now()->toDateString(),
            'status'            => $status,
            'extraction_status' => $status,
            'version'           => 1,
        ]);
    }

    private function addItemWithPrice(RequestModel $request, float $qty, float $cost, bool $includesTax, int $taxId): void
    {
        $item = $request->items()->create([
            'line_no'  => $request->items()->count() + 1,
            'name_raw' => 'Item Quotation',
            'item_id'  => Item::where('code', 'ITEM-SEED-01')->firstOrFail()->id,
            'unit_id'  => Unit::where('code', 'PCS')->firstOrFail()->id,
            'quantity' => $qty,
        ]);

        $item->priceOptions()->create([
            'kind'               => 'vendor',
            'label'              => 'Vendor Quotation',
            'cost_price'         => $cost,
            'price_includes_tax' => $includesTax,
            'tax_rate_id'        => $taxId,
            'is_selected'        => true,
            'source'             => 'manual',
        ]);
    }

    #[Test]
    public function approved_request_can_print_quotation_with_tax_totals(): void
    {
        $pic = $this->pic();
        $request = $this->makeRequest($pic, 'approved');
        $ppn11 = TaxRate::where('rate', 0.1100)->firstOrFail();

        $this->addItemWithPrice($request, 2, 1_000_000, false, $ppn11->id); // exclude tax
        $this->addItemWithPrice($request, 1, 500_000, true, $ppn11->id);    // include tax

        $response = $this->actingAs($pic)->get("/print/request-quotation/{$request->id}");
        $response->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Print/Quotation')
                ->where('quotation.request.request_number', $request->request_number)
                ->where('totals.taxAmount', fn ($value) => abs((float) $value - 269_549.55) < 0.05)
                ->where('totals.total', fn ($value) => abs((float) $value - 2_720_000.0) < 0.5)
                ->where('totals.subtotal', fn ($value) => abs((float) $value - 2_450_450.45) < 0.05)
                ->where('totals.taxRate', fn ($value) => abs((float) $value - 11.0) < 0.05)
            );
    }

    #[Test]
    public function quotation_print_is_blocked_before_price_approval(): void
    {
        $pic = $this->pic();
        $request = $this->makeRequest($pic, 'in_pricing');

        $this->actingAs($pic)
            ->get("/print/request-quotation/{$request->id}")
            ->assertStatus(422);
    }

    #[Test]
    public function quotation_print_allowed_for_sent_and_complete_status(): void
    {
        $pic = $this->pic();
        $ppn11 = TaxRate::where('rate', 0.1100)->firstOrFail();

        foreach (['sent', 'complete'] as $status) {
            $request = $this->makeRequest($pic, $status);
            $this->addItemWithPrice($request, 1, 100_000, false, $ppn11->id);

            $this->actingAs($pic)
                ->get("/print/request-quotation/{$request->id}")
                ->assertOk();
        }
    }

    #[Test]
    public function other_pic_can_print_quotation_of_approved_request(): void
    {
        $owner = $this->pic();
        $viewer = User::firstOrCreate(['email' => 'quo.viewer@sillo.test'], ['name' => 'Viewer', 'password' => bcrypt('password')]);
        $viewer->syncRoles(['finance']);

        $request = $this->makeRequest($owner, 'approved');
        $this->addItemWithPrice($request, 1, 200_000, false, TaxRate::where('rate', 0.11)->firstOrFail()->id);

        $this->actingAs($viewer)
            ->get("/print/request-quotation/{$request->id}")
            ->assertOk();
    }
}
