<?php

namespace Database\Seeders;

use App\Models\Currency;
use Illuminate\Database\Seeder;

class CurrencySeeder extends Seeder
{
    public function run(): void
    {
        $currencies = [
            ['code' => 'IDR', 'name' => 'Rupiah Indonesia', 'symbol' => 'Rp', 'sort_order' => 1],
            ['code' => 'USD', 'name' => 'Dolar Amerika Serikat', 'symbol' => '$', 'sort_order' => 2],
            ['code' => 'EUR', 'name' => 'Euro', 'symbol' => '€', 'sort_order' => 3],
            ['code' => 'SGD', 'name' => 'Dolar Singapura', 'symbol' => 'S$', 'sort_order' => 4],
            ['code' => 'JPY', 'name' => 'Yen Jepang', 'symbol' => '¥', 'sort_order' => 5],
            ['code' => 'CNY', 'name' => 'Yuan Renminbi Tiongkok', 'symbol' => '¥', 'sort_order' => 6],
            ['code' => 'KRW', 'name' => 'Won Korea Selatan', 'symbol' => '₩', 'sort_order' => 7],
            ['code' => 'GBP', 'name' => 'Pound Sterling', 'symbol' => '£', 'sort_order' => 8],
            ['code' => 'AUD', 'name' => 'Dolar Australia', 'symbol' => 'A$', 'sort_order' => 9],
            ['code' => 'MYR', 'name' => 'Ringgit Malaysia', 'symbol' => 'RM', 'sort_order' => 10],
        ];

        foreach ($currencies as $currency) {
            $model = Currency::withTrashed()->firstOrNew(['code' => $currency['code']]);
            $model->fill([...$currency, 'is_active' => true]);
            $model->deleted_at = null;
            $model->save();
        }
    }
}
