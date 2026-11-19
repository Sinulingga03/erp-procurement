<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Alur baru: ekstraksi PDF langsung masuk tahap Input Harga (in_pricing),
     * tanpa state antara "Perlu Review" (needs_review).
     */
    public function up(): void
    {
        DB::table('requests')
            ->where('extraction_status', 'needs_review')
            ->update(['extraction_status' => 'in_pricing', 'updated_at' => now()]);
    }

    public function down(): void
    {
        // Tidak dikembalikan: status lama tidak bisa dibedakan lagi.
    }
};
