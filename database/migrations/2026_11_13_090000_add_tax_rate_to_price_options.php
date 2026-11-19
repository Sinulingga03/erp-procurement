<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pilihan pajak untuk opsi harga: mengacu ke tabel tax_rates yang sudah ada.
 * Aditif: kolom nullable, data lama tidak berubah (dianggap tanpa pajak).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('price_options', function (Blueprint $table) {
            $table->foreignId('tax_rate_id')->nullable()->after('price_includes_tax')
                ->constrained('tax_rates')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('price_options', function (Blueprint $table) {
            $table->dropConstrainedForeignId('tax_rate_id');
        });
    }
};
