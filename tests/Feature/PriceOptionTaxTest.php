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
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** Pemilihan pajak pada input harga (opsi harga). */
class PriceOptionTaxTest extends TestCase
{
    private function pic(): User
    {
        $user = User::firstOrCreate(['email' => 'tax.pic@sillo.test'], ['name' => 'PIC Pajak', 'password' => bcrypt('password')]);
        $user->syncRoles(['pic-purchasing']);

        return $user;
    }

    private function requestWithItem(User $pic): array
    {
        $request = RequestModel::create([
            'request_number'    => 'PR/TAX/' . random_int(10000, 99999),
            'customer_id'       => Customer::where('code', 'CUST-SEED-01')->firstOrFail()->id,
            'vessel_id'         => Vessel::where('code', 'VES-SEED-01')->firstOrFail()->id,
            'pic_id'            => $pic->id,
            'request_date'      => now()->toDateString(),
            'status'            => 'draft',
            'extraction_status' => 'in_pricing',
            'version'           => 1,
        ]);

        $item = $request->items()->create([
            'line_no'  => 1,
            'name_raw' => 'Item Pajak',
            'item_id'  => Item::where('code', 'ITEM-SEED-01')->firstOrFail()->id,
            'unit_id'  => Unit::where('code', 'PCS')->firstOrFail()->id,
            'quantity' => 1,
        ]);

        return [$request, $item];
    }

    #[Test]
    public function price_option_stores_selected_tax_rate(): void
    {
        $pic = $this->pic();
        [$request, $item] = $this->requestWithItem($pic);
        $ppn11 = TaxRate::where('rate', 0.1100)->firstOrFail();

        $this->actingAs($pic)
            ->post("/requests/{$request->id}/items/{$item->id}/price-options", [
                'kind'          => 'vendor',
                'label'         => 'Vendor Pajak',
                'cost_price'    => 1000000,
                'tax_rate_id'   => $ppn11->id,
                'is_selected'   => true,
                'version'       => $request->version,
            ])
            ->assertRedirect();

        $option = PriceOption::where('request_item_id', $item->id)->latest('id')->firstOrFail();
        $this->assertSame($ppn11->id, (int) $option->tax_rate_id);
        $this->assertSame('PPN 11%', $option->taxRate->name);
        $this->assertSame('1000000.00', $option->cost_price);
    }

    #[Test]
    public function price_option_accepts_no_tax(): void
    {
        $pic = $this->pic();
        [$request, $item] = $this->requestWithItem($pic);
        $zero = TaxRate::where('rate', 0)->firstOrFail();

        $this->actingAs($pic)
            ->post("/requests/{$request->id}/items/{$item->id}/price-options", [
                'kind'        => 'stock',
                'label'       => 'Stok Gudang',
                'cost_price'  => 250000,
                'tax_rate_id' => $zero->id,
                'version'     => $request->version,
            ])
            ->assertRedirect();

        $option = PriceOption::where('request_item_id', $item->id)->latest('id')->firstOrFail();
        $this->assertSame(0.0, (float) $option->taxRate->rate);
    }

    #[Test]
    public function invalid_tax_rate_is_rejected(): void
    {
        $pic = $this->pic();
        [$request, $item] = $this->requestWithItem($pic);

        $this->actingAs($pic)
            ->post("/requests/{$request->id}/items/{$item->id}/price-options", [
                'kind'        => 'vendor',
                'label'       => 'Vendor Salah Pajak',
                'cost_price'  => 1000,
                'tax_rate_id' => 999999,
                'version'     => $request->version,
            ])
            ->assertSessionHasErrors('tax_rate_id');

        $this->assertSame(0, PriceOption::where('request_item_id', $item->id)->count());
    }

    #[Test]
    public function detail_payload_exposes_tax_for_price_options(): void
    {
        $pic = $this->pic();
        [$request, $item] = $this->requestWithItem($pic);
        $ppn12 = TaxRate::where('rate', 0.1200)->firstOrFail();

        $option = $item->priceOptions()->create([
            'kind'               => 'vendor',
            'label'              => 'Vendor 12%',
            'cost_price'         => 500000,
            'price_includes_tax' => true,
            'tax_rate_id'        => $ppn12->id,
            'is_selected'        => true,
            'source'             => 'manual',
        ]);

        $response = $this->actingAs($pic)->getJson("/requests/{$request->id}/detail");
        $response->assertOk();

        $payload = collect($response->json('request.items'))->firstWhere('id', $item->id);
        $optionPayload = collect($payload['price_options'])->firstWhere('id', $option->id);

        $this->assertSame($ppn12->id, $optionPayload['tax_rate_id']);
        $this->assertSame('PPN 12%', $optionPayload['tax']['name']);
        $this->assertSame(0.12, $optionPayload['tax']['rate']);
        $this->assertTrue((bool) $optionPayload['price_includes_tax']);
    }
}
