<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Satu opsi harga terpilih per item, ditegakkan di level database.
     * MySQL tidak punya partial unique index, jadi dipakai generated column:
     * hanya baris is_selected = 1 yang menghasilkan request_item_id, sisanya NULL.
     */
    public function up(): void
    {
        $duplicates = DB::table('price_options')
            ->select('request_item_id')
            ->groupBy('request_item_id')
            ->havingRaw('SUM(is_selected) > 1')
            ->pluck('request_item_id');

        if ($duplicates->isNotEmpty()) {
            throw new RuntimeException(
                'price_options memiliki lebih dari satu is_selected pada item: ' . $duplicates->implode(', ')
                . '. Perbaiki data sebelum menjalankan migrasi.'
            );
        }

        DB::statement(
            "ALTER TABLE price_options
             ADD COLUMN selected_item_key BIGINT UNSIGNED
             GENERATED ALWAYS AS (IF(is_selected = 1, request_item_id, NULL)) STORED,
             ADD UNIQUE KEY price_options_selected_item_unique (selected_item_key)"
        );
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE price_options DROP INDEX price_options_selected_item_unique, DROP COLUMN selected_item_key');
    }
};
