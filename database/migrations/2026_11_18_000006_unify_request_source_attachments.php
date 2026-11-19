<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Satukan jalur lampiran: tabel attachments (polymorphic) menjadi satu-satunya
     * sumber kebenaran. Kolom requests.source_attachment_id dipertahankan sebagai
     * referensi legacy, tetapi baris polymorphic milik request yang bersangkutan
     * diselaraskan lebih dulu.
     */
    public function up(): void
    {
        $rows = DB::table('requests')
            ->whereNotNull('source_attachment_id')
            ->get(['id', 'source_attachment_id']);

        foreach ($rows as $row) {
            $attachment = DB::table('attachments')->where('id', $row->source_attachment_id)->first();
            if (! $attachment) {
                continue;
            }

            if ((int) $attachment->attachable_id !== (int) $row->id
                || $attachment->attachable_type !== 'App\\Models\\Request') {
                DB::table('attachments')
                    ->where('id', $row->source_attachment_id)
                    ->update([
                        'attachable_type' => 'App\\Models\\Request',
                        'attachable_id'   => $row->id,
                    ]);
            }
        }
    }

    public function down(): void
    {
        // Tidak ada perubahan yang dibalik: penyelarasan data bersifat idempoten.
    }
};
