<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DocumentSequence
{
    public static function next(string $scope, string $period): int
    {
        // Insert baris jika belum ada (idempotent). Race aman karena unique (scope,period).
        DB::table('document_sequences')
            ->insertOrIgnore([
                'scope'        => $scope,
                'period'       => $period,
                'last_number'  => 0,
                'created_at'   => now(),
                'updated_at'   => now(),
            ]);

        // Lock baris untuk transaksi ini, lalu increment.
        $row = DB::table('document_sequences')
            ->where('scope', $scope)
            ->where('period', $period)
            ->lockForUpdate()
            ->first(['id', 'last_number']);

        if (! $row) {
            // Seharusnya tidak terjadi karena insertOrIgnore di atas,
            // tapi guard bila ada race aneh.
            throw ValidationException::withMessages([
                'sequence' => 'Gagal mengunci urutan nomor. Coba lagi.',
            ]);
        }

        $next = (int) $row->last_number + 1;

        DB::table('document_sequences')
            ->where('id', $row->id)
            ->update([
                'last_number' => $next,
                'updated_at'  => now(),
            ]);

        return $next;
    }
}