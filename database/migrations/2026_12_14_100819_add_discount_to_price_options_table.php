<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('price_options', function (Blueprint $table) {
            // Diskon per opsi harga dalam persen (0-100), dipotong dari harga pokok
            // sebelum pemecahan DPP/pajak.
            $table->decimal('discount_pct', 5, 2)->default(0)->after('tax_rate_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('price_options', function (Blueprint $table) {
            $table->dropColumn('discount_pct');
        });
    }
};
