<?php

namespace App\Services;

use App\Models\Vendor;

class VendorAutoService
{
    /**
     * Normalisasi nama vendor untuk mencegah duplikasi karena beda kapital,
     * spasi ganda, atau tanda titik/koma (mis. "PT. Sillo" vs "pt sillo").
     */
    public static function normalizeName(string $name): string
    {
        $s = mb_strtolower(trim($name));
        $s = str_replace(['.', ','], ' ', $s);
        $s = preg_replace('/\s+/', ' ', $s) ?? $s;

        return trim($s);
    }

    /**
     * Cari vendor berdasarkan nama (eksak atau ternormalisasi), atau buat baru
     * di tabel master vendors bila belum ada.
     */
    public function resolveOrCreate(string $rawName): Vendor
    {
        $cleanName = trim(preg_replace('/\s+/', ' ', $rawName) ?? $rawName);
        $normalized = self::normalizeName($cleanName);

        // 1. Cek kecocokan persis (case-insensitive)
        $exact = Vendor::whereRaw('LOWER(name) = ?', [mb_strtolower($cleanName)])->first();
        if ($exact) {
            return $exact;
        }

        // 2. Persempit kandidat di SQL memakai kata terpanjang lalu cocokkan versi normalisasi di PHP
        $words = array_values(array_filter(
            explode(' ', $normalized),
            fn (string $w) => mb_strlen($w) >= 2 && ! in_array($w, ['pt', 'cv', 'ud', 'pd', 'tbk'], true)
        ));

        $candidatesQuery = Vendor::query();
        if (! empty($words)) {
            usort($words, fn (string $a, string $b) => mb_strlen($b) <=> mb_strlen($a));
            $anchor = $words[0];
            $candidatesQuery->whereRaw('LOWER(name) LIKE ?', ['%' . $anchor . '%']);
        }

        foreach ($candidatesQuery->get(['id', 'code', 'name', 'is_active']) as $candidate) {
            if (self::normalizeName($candidate->name) === $normalized) {
                return $candidate;
            }
        }

        // 3. Belum ada → buat record baru di master vendors
        $nextSeq = (int) Vendor::withTrashed()->max('id') + 1;
        do {
            $code = sprintf('VND-%04d', $nextSeq);
            $nextSeq++;
        } while (Vendor::withTrashed()->where('code', $code)->exists());

        return Vendor::create([
            'code'             => $code,
            'name'             => $cleanName,
            'default_top_days' => 30,
            'is_active'        => true,
        ]);
    }
}
