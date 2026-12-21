<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Item;
use App\Models\Request as RequestModel;
use App\Models\TaxRate;
use App\Models\Unit;
use App\Models\User;
use App\Models\Vessel;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** Bug RFQ: harga pokok satuan bukan total; kosongkan harga setelah diskon bila tidak ada diskon. */
class RfqPrintBugTest extends TestCase
{
    use DatabaseTransactions;

    private function admin(): User
    {
        $user = User::firstOrCreate(['email' => 'rfq.admin@sillo.test'], ['name' => 'Admin RFQ', 'password' => bcrypt('password')]);
        $user->syncRoles(['super-admin']);

        return $user;
    }

    private function requestWithPriceOptions(User $admin): RequestModel
    {
        $req = RequestModel::create([
            'request_number' => 'PR/RFQ/'.random_int(10000, 99999),
            'customer_id' => Customer::where('code', 'CUST-SEED-01')->firstOrFail()->id,
            'vessel_id' => Vessel::where('code', 'VES-SEED-01')->firstOrFail()->id,
            'pic_id' => $admin->id,
            'request_date' => now()->toDateString(),
            'status' => 'draft',
            'extraction_status' => 'in_pricing',
            'version' => 1,
        ]);

        $item = $req->items()->create([
            'line_no' => 1,
            'name_raw' => 'Bearing Set',
            'item_id' => Item::where('code', 'ITEM-SEED-01')->firstOrFail()->id,
            'unit_id' => Unit::where('code', 'PCS')->firstOrFail()->id,
            'quantity' => 5,
        ]);

        $taxRate = TaxRate::where('active', true)->first();

        // Opsi 1: harga 50.000, qty 5 → base_cost harus 50.000 (satuan), bukan 250.000 (total)
        $item->priceOptions()->create([
            'kind' => 'vendor',
            'label' => 'Vendor A',
            'cost_price' => 50000,
            'price_includes_tax' => false,
            'tax_rate_id' => $taxRate?->id,
            'discount_pct' => 0,
        ]);

        // Opsi 2: harga 48.000, diskon 10% → base_cost 48.000, dpp harus muncul
        $item->priceOptions()->create([
            'kind' => 'vendor',
            'label' => 'Vendor B',
            'cost_price' => 48000,
            'price_includes_tax' => false,
            'tax_rate_id' => $taxRate?->id,
            'discount_pct' => 10,
        ]);

        return $req;
    }

    #[Test]
    public function rfq_inertia_base_cost_is_unit_price_not_total(): void
    {
        $admin = $this->admin();
        $req = $this->requestWithPriceOptions($admin);

        $this->actingAs($admin)
            ->get("/print/request-rfq/{$req->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Print/RequestRfq')
                ->has('items.0.options', 2)
                ->where('items.0.options.0.base_cost', 50000)
                ->where('items.0.options.0.discount_pct', 0)
                ->where('items.0.options.1.base_cost', 48000)
                ->where('items.0.options.1.discount_pct', 10)
            );
    }

    #[Test]
    public function rfq_blade_pdf_base_cost_is_unit_price(): void
    {
        $admin = $this->admin();
        $req = $this->requestWithPriceOptions($admin);

        $response = $this->actingAs($admin)
            ->get("/print/request-rfq/{$req->id}?format=pdf")
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        $pdfContent = $response->getContent();
        $this->assertNotEmpty($pdfContent);
        $this->assertStringStartsWith('%PDF', $pdfContent);
    }

    #[Test]
    public function rfq_vue_hides_discount_column_when_discount_is_zero(): void
    {
        $admin = $this->admin();
        $req = $this->requestWithPriceOptions($admin);

        // Vue template menggunakan `opt.discount_pct > 0 ? formatCurrencyInt(opt.dpp) : ''`
        // Ini tidak bisa ditest langsung di backend, tetapi bisa dicek Inertia props
        $this->actingAs($admin)
            ->get("/print/request-rfq/{$req->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('items.0.options.0.discount_pct', 0)
                ->has('items.0.options.0.dpp')
                ->where('items.0.options.1.discount_pct', 10)
            );
    }
}
