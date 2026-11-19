<?php

namespace App\Http\Controllers\Concerns;

use Illuminate\Http\Request;

/**
 * Batas tunggal untuk parameter `per_page`.
 *
 * Tanpa clamp, `?per_page=100000` memaksa satu query menarik seluruh tabel
 * (termasuk relasi) ke memori — vektor DoS yang murah.
 */
trait ClampsPerPage
{
    protected function perPage(Request $request, int $default = 15, int $max = 100): int
    {
        $raw = $request->query('per_page', $default);

        if (! is_numeric($raw)) {
            $raw = $default;
        }

        return min(max((int) $raw, 5), $max);
    }

    /**
     * Mode "tampilkan semua" (per_page=-1 atau all) untuk halaman master data
     * yang butuh seluruh baris tanpa paginasi. Tetap dibatasi agar tidak
     * menarik tabel raksasa tanpa batas.
     */
    protected function wantsAll(Request $request): bool
    {
        $raw = $request->query('per_page');

        return $raw === '-1' || $raw === 'all' || $raw === 'ALL';
    }

    protected function allRowsLimit(): int
    {
        return 5000;
    }
}
