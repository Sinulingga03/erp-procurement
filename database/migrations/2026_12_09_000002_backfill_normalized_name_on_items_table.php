<?php

use App\Models\Item;
use App\Services\Items\ItemMasterService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Isi normalized_name untuk item lama yang masih NULL, supaya pencocokan
     * anti-duplikat hasil ekstraksi bekerja untuk seluruh master data.
     */
    public function up(): void
    {
        if (! Schema::hasColumn('items', 'normalized_name')) {
            return;
        }

        Item::withTrashed()
            ->select('id', 'name')
            ->chunkById(500, function ($items) {
                foreach ($items as $item) {
                    $normalized = ItemMasterService::normalizeName($item->name);

                    Item::withTrashed()->whereKey($item->id)->update([
                        'normalized_name' => $normalized !== '' ? $normalized : null,
                    ]);
                }
            });
    }

    public function down(): void
    {
        // Tidak dibalik: kolom tetap berisi nilai hasil normalisasi yang valid.
    }
};
