<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Item;
use App\Models\PriceOption;
use App\Models\Request as RequestModel;
use App\Models\Unit;
use App\Models\User;
use App\Models\Vessel;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** Inline edit price option tanpa availability (mirip payload frontend). */
class InlinePriceOptionTest extends TestCase
{
    private function user(): User
    {
        $user = User::firstOrCreate(
            ['email' => 'inline.price@test'],
            ['name' => 'Inline Price User', 'password' => bcrypt('password')]
        );
        $user->syncRoles(['finance-admin']);
        return $user;
    }

    private function requestWithItem(User $user): array
    {
        $customer = Customer::where('code', 'CUST-SEED-01')->firstOrFail();
        $vessel = Vessel::where('code', 'VES-SEED-01')->firstOrFail();

        $request = RequestModel::create([
            'request_number'    => 'PR/INLINE/' . random_int(10000, 99999),
            'customer_id'       => $customer->id,
            'vessel_id'         => $vessel->id,
            'pic_id'            => $user->id,
            'request_date'      => now()->toDateString(),
            'status'            => 'draft',
            'extraction_status' => 'in_pricing',
            'version'           => 1,
        ]);

        $item = $request->items()->create([
            'line_no'  => 1,
            'name_raw' => 'Item Inline',
            'item_id'  => Item::where('code', 'ITEM-SEED-01')->firstOrFail()->id,
            'unit_id'  => Unit::where('code', 'PCS')->firstOrFail()->id,
            'quantity' => 1,
        ]);

        return [$request, $item];
    }

    #[Test]
    public function inline_store_price_option_without_availability_succeeds(): void
    {
        $user = $this->user();
        [$request, $item] = $this->requestWithItem($user);

        // Payload persis seperti yang dikirim frontend startInlineItemEdit -> saveInlineItemEdit
        // (tanpa availability, lead_time_days)
        $payload = [
            'kind'               => 'vendor',
            'label'              => 'Manual Price',
            'vendor_id'          => null,
            'cost_price'         => 123456.78,
            'price_includes_tax' => false,
            'tax_rate_id'        => null,
            'is_selected'        => true,
            'version'            => $request->version,
        ];

        $this->actingAs($user)
            ->withHeaders([
                'Accept' => 'application/json',
                'X-Requested-With' => 'XMLHttpRequest',
            ])
            ->post("/requests/{$request->id}/items/{$item->id}/price-options", $payload)
            ->assertStatus(200);

        $option = PriceOption::where('request_item_id', $item->id)->latest('id')->firstOrFail();
        $this->assertSame('123456.78', (string) $option->cost_price);
        $this->assertTrue($option->is_selected);
        $this->assertNull($option->availability); // default null
    }

    #[Test]
    public function inline_update_cost_price_only_succeeds(): void
    {
        $user = $this->user();
        [$request, $item] = $this->requestWithItem($user);

        // Buat opsi harga awal
        $option = $item->priceOptions()->create([
            'kind'         => 'vendor',
            'label'        => 'Initial',
            'cost_price'   => 10000,
            'is_selected'  => true,
        ]);
        $request->version = 2;
        $request->save();

        $payload = [
            'cost_price' => 25000.50,
            'version'    => $request->version,
        ];

        $this->actingAs($user)
            ->withHeaders([
                'Accept' => 'application/json',
                'X-Requested-With' => 'XMLHttpRequest',
            ])
            ->patch("/requests/{$request->id}/price-options/{$option->id}", $payload)
            ->assertStatus(200);

        $option->refresh();
        $this->assertSame('25000.50', (string) $option->cost_price);
    }

    #[Test]
    public function inline_update_full_source_option_including_kind_succeeds(): void
    {
        $user = $this->user();
        [$request, $item] = $this->requestWithItem($user);

        $option = $item->priceOptions()->create([
            'kind'               => 'vendor',
            'label'              => 'Vendor Lama',
            'brand'              => 'Yanmar',
            'availability'       => 'indent',
            'lead_time_days'     => 14,
            'cost_price'         => 50000,
            'price_includes_tax' => false,
            'is_selected'        => false,
        ]);

        $payload = [
            'kind'               => 'stock',
            'label'              => 'Stok Gudang Surabaya',
            'vendor_id'          => null,
            'brand'              => 'CAT',
            'availability'       => 'ready',
            'lead_time_days'     => null,
            'cost_price'         => 45000,
            'price_includes_tax' => true,
            'note'               => 'Siap kirim',
            'version'            => $request->version,
        ];

        $this->actingAs($user)
            ->withHeaders([
                'Accept' => 'application/json',
                'X-Requested-With' => 'XMLHttpRequest',
            ])
            ->patch("/requests/{$request->id}/price-options/{$option->id}", $payload)
            ->assertStatus(200)
            ->assertJsonPath('ok', true);

        $option->refresh();
        $this->assertSame('stock', $option->kind);
        $this->assertSame('Stok Gudang Surabaya', $option->label);
        $this->assertNull($option->vendor_id);
        $this->assertSame('CAT', $option->brand);
        $this->assertSame('ready', $option->availability);
        $this->assertNull($option->lead_time_days);
        $this->assertSame('45000.00', (string) $option->cost_price);
        $this->assertTrue($option->price_includes_tax);
        $this->assertSame('Siap kirim', $option->note);
    }

    #[Test]
    public function store_price_option_is_rejected_for_unmapped_item(): void
    {
        $user = $this->user();
        [$request, $item] = $this->requestWithItem($user);
        $item->update(['item_id' => null]);

        $this->actingAs($user)
            ->withHeaders([
                'Accept' => 'application/json',
                'X-Requested-With' => 'XMLHttpRequest',
            ])
            ->post("/requests/{$request->id}/items/{$item->id}/price-options", [
                'kind'               => 'vendor',
                'label'              => 'Manual Price',
                'cost_price'         => 1000,
                'price_includes_tax' => false,
                'is_selected'        => true,
                'version'            => $request->version,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('item_id');

        $this->assertSame(0, PriceOption::where('request_item_id', $item->id)->count());
    }

    #[Test]
    public function update_price_option_is_rejected_for_unmapped_item(): void
    {
        $user = $this->user();
        [$request, $item] = $this->requestWithItem($user);

        $option = $item->priceOptions()->create([
            'kind'               => 'vendor',
            'label'              => 'Manual Price',
            'cost_price'         => 1000,
            'price_includes_tax' => false,
            'is_selected'        => true,
            'version'            => $request->version,
        ]);

        $item->update(['item_id' => null]);

        $this->actingAs($user)
            ->withHeaders([
                'Accept' => 'application/json',
                'X-Requested-With' => 'XMLHttpRequest',
            ])
            ->patch("/requests/{$request->id}/price-options/{$option->id}", [
                'cost_price' => 9999,
                'version'    => $request->version,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('item_id');

        $this->assertSame('1000.00', (string) $option->fresh()->cost_price);
    }
}