<?php

namespace Tests\Feature;

use App\Models\Currency;
use App\Models\Customer;
use App\Models\Item;
use App\Models\PriceOption;
use App\Models\Request as RequestModel;
use App\Models\Unit;
use App\Models\User;
use App\Models\Vessel;
use Database\Seeders\CurrencySeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** Mata uang asing pada input harga opsi (kurs manual, total tetap IDR). */
class CurrencyPriceOptionTest extends TestCase
{
    use DatabaseTransactions;

    private function pic(): User
    {
        $user = User::firstOrCreate(['email' => 'currency.pic@sillo.test'], ['name' => 'PIC Kurs', 'password' => bcrypt('password')]);
        $user->syncRoles(['pic-purchasing']);

        return $user;
    }

    private function admin(): User
    {
        $user = User::firstOrCreate(['email' => 'currency.admin@sillo.test'], ['name' => 'Admin Kurs', 'password' => bcrypt('password')]);
        Role::firstOrCreate(['name' => 'super-admin']);
        $user->syncRoles(['super-admin']);

        return $user;
    }

    private function requestWithItem(User $pic): array
    {
        $request = RequestModel::create([
            'request_number' => 'PR/CUR/'.random_int(10000, 99999),
            'customer_id' => Customer::where('code', 'CUST-SEED-01')->firstOrFail()->id,
            'vessel_id' => Vessel::where('code', 'VES-SEED-01')->firstOrFail()->id,
            'pic_id' => $pic->id,
            'request_date' => now()->toDateString(),
            'status' => 'draft',
            'extraction_status' => 'in_pricing',
            'version' => 1,
        ]);

        $item = $request->items()->create([
            'line_no' => 1,
            'name_raw' => 'Item Kurs',
            'item_id' => Item::where('code', 'ITEM-SEED-01')->firstOrFail()->id,
            'unit_id' => Unit::where('code', 'PCS')->firstOrFail()->id,
            'quantity' => 1,
        ]);

        return [$request, $item];
    }

    #[Test]
    public function currency_seeder_has_common_ship_transaction_currencies(): void
    {
        $this->seed(CurrencySeeder::class);

        foreach (['IDR', 'USD', 'EUR', 'SGD', 'JPY', 'CNY'] as $code) {
            $this->assertTrue(Currency::where('code', $code)->where('is_active', true)->exists(), "Mata uang {$code} belum ada.");
        }
    }

    #[Test]
    public function foreign_currency_price_is_converted_to_idr_with_manual_rate(): void
    {
        $this->seed(CurrencySeeder::class);
        $pic = $this->pic();
        [$request, $item] = $this->requestWithItem($pic);

        $this->actingAs($pic)
            ->post("/requests/{$request->id}/items/{$item->id}/price-options", [
                'kind' => 'vendor',
                'label' => 'Vendor Pelayaran',
                'cost_price' => 2008000,
                'currency_code' => 'USD',
                'exchange_rate' => 16000,
                'foreign_price' => 125.5,
                'version' => $request->version,
            ])
            ->assertRedirect();

        $option = PriceOption::where('request_item_id', $item->id)->latest('id')->firstOrFail();
        $this->assertSame('USD', $option->currency_code);
        $this->assertSame('16000.0000', $option->exchange_rate);
        $this->assertSame('125.50', $option->foreign_price);
        $this->assertSame('2008000.00', $option->cost_price);
        $this->assertSame(125.5, (float) $option->originalPrice());
    }

    #[Test]
    public function foreign_currency_requires_positive_rate(): void
    {
        $this->seed(CurrencySeeder::class);
        $pic = $this->pic();
        [$request, $item] = $this->requestWithItem($pic);

        $this->actingAs($pic)
            ->post("/requests/{$request->id}/items/{$item->id}/price-options", [
                'kind' => 'vendor',
                'label' => 'Vendor Kurs Nol',
                'cost_price' => 100,
                'currency_code' => 'SGD',
                'exchange_rate' => 0,
                'foreign_price' => 100,
                'version' => $request->version,
            ])
            ->assertSessionHasErrors('exchange_rate');

        $this->assertSame(0, PriceOption::where('request_item_id', $item->id)->count());
    }

    #[Test]
    public function update_switches_currency_to_idr_and_clears_foreign_price(): void
    {
        $this->seed(CurrencySeeder::class);
        $pic = $this->pic();
        [$request, $item] = $this->requestWithItem($pic);

        $option = $item->priceOptions()->create([
            'kind' => 'vendor',
            'label' => 'Vendor Jepang',
            'cost_price' => 16000000,
            'currency_code' => 'JPY',
            'exchange_rate' => 1600,
            'foreign_price' => 10000,
            'price_includes_tax' => false,
        ]);

        $this->actingAs($pic)
            ->patch("/requests/{$request->id}/price-options/{$option->id}", [
                'cost_price' => 750000,
                'currency_code' => 'IDR',
                'exchange_rate' => 1,
                'foreign_price' => null,
                'version' => $request->version,
            ])
            ->assertRedirect();

        $option->refresh();
        $this->assertSame('IDR', $option->currency_code);
        $this->assertSame('750000.00', $option->cost_price);
        $this->assertNull($option->foreign_price);
        $this->assertSame(1.0, (float) $option->exchange_rate);
    }

    #[Test]
    public function master_currency_can_be_created_updated_and_blocked_from_delete_when_used(): void
    {
        $this->seed(CurrencySeeder::class);
        $admin = $this->admin();
        $pic = $this->pic();
        [$request, $item] = $this->requestWithItem($pic);

        $this->actingAs($admin)
            ->post(route('currencies.store'), [
                'code' => 'hkd',
                'name' => 'Dolar Hong Kong',
                'symbol' => 'HK$',
                'is_active' => true,
                'sort_order' => 20,
            ])
            ->assertRedirect(route('currencies.index'));

        $currency = Currency::where('code', 'HKD')->firstOrFail();
        $this->assertSame('Dolar Hong Kong', $currency->name);

        $this->actingAs($admin)
            ->patch(route('currencies.update', $currency), [
                'code' => 'HKD',
                'name' => 'Dolar Hong Kong (update)',
                'symbol' => 'HK$',
                'is_active' => true,
                'sort_order' => 21,
            ])
            ->assertRedirect(route('currencies.index'));
        $this->assertSame('Dolar Hong Kong (update)', $currency->fresh()->name);

        $item->priceOptions()->create([
            'kind' => 'vendor',
            'label' => 'Vendor HK',
            'cost_price' => 2000000,
            'currency_code' => 'HKD',
            'exchange_rate' => 2000,
            'foreign_price' => 1000,
        ]);

        $this->actingAs($admin)
            ->delete(route('currencies.destroy', $currency))
            ->assertSessionHas('error');
        $this->assertNotSoftDeleted($currency);
    }
}
