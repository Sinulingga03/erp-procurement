<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('price_options', function (Blueprint $table) {
            $table->string('currency_code', 10)->default('IDR')->after('cost_price');
            $table->decimal('exchange_rate', 18, 4)->default(1)->after('currency_code');
            $table->decimal('foreign_price', 18, 2)->nullable()->after('exchange_rate');
        });
    }

    public function down(): void
    {
        Schema::table('price_options', function (Blueprint $table) {
            $table->dropColumn(['currency_code', 'exchange_rate', 'foreign_price']);
        });
    }
};
