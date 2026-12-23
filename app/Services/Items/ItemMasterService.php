<?php

namespace App\Services\Items;

use App\Models\Item;
use App\Models\ItemAlias;
use App\Models\Unit;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Sinkronisasi item hasil ekstraksi dokumen ke master data Item (Barang/Jasa).
 *
 * Aturan anti-duplikat:
 *  1. Cocokkan nama ternormalisasi secara persis (kolom items.normalized_name).
 *  2. Cocokkan alias ternormalisasi (tabel item_aliases).
 *  3. Cocokkan kemiripan nama (similar_text + Levenshtein) di atas ambang.
 *  4. Bila tidak ada yang cocok, buat item baru dengan nomor item otomatis (ITM-###).
 * Setiap nama mentah yang berhasil dicocokkan didaftarkan sebagai alias agar
 * dokumen berikutnya dengan penulisan berbeda langsung tertaut ke item yang sama.
 */
class ItemMasterService
{
    /** Ambang kemiripan (%) agar dua nama dianggap item yang sama. */
    public const SIMILARITY_THRESHOLD = 95.0;

    /** Panjang minimum nama ternormalisasi agar pencocokan kemiripan dipakai. */
    public const SIMILARITY_MIN_LENGTH = 12;

    public const CODE_PREFIX = 'ITM-';

    public const CODE_PAD = 3;

    private const MAX_NAME_LENGTH = 255;

    private static function truncate(string $value, int $limit = 255): string
    {
        return mb_strlen($value) > $limit ? mb_substr($value, 0, $limit) : $value;
    }

    /**
     * Normalisasi nama item: huruf kecil, tanpa tanda baca, spasi tunggal,
     * dan batas huruf/angka dipisah supaya "FF5052" == "FF 5052".
     * "Filter  Solar FF-5052 " -> "filter solar ff 5052"
     */
    public static function normalizeName(?string $name): string
    {
        $name = self::truncate((string) $name);
        if ($name === '') {
            return '';
        }

        $name = Str::ascii($name);
        $name = mb_strtolower($name, 'UTF-8');
        $name = preg_replace('/[^a-z0-9]+/u', ' ', $name) ?? '';
        $name = preg_replace('/(?<=[a-z])(?=\d)|(?<=\d)(?=[a-z])/u', ' ', $name) ?? '';
        $name = trim(preg_replace('/\s+/u', ' ', $name) ?? '');

        return self::truncate($name);
    }

    /**
     * Cari item master yang cocok, atau buat baru bila belum ada.
     *
     * @param bool $exactOnly Jika true, hanya cocokkan 100% exact/alias; skip fuzzy similarity
     * @return array{item: Item, created: bool, matched_by: string, similarity: float|null}
     */
    public function resolveOrCreate(
        string $nameRaw,
        ?int $unitId = null,
        ?string $category = null,
        ?string $spec = null,
        bool $exactOnly = false,
    ): array {
        $displayName = $this->displayName($nameRaw);
        $normalized = self::normalizeName($displayName);

        if ($normalized === '') {
            throw new \InvalidArgumentException('Nama item kosong, tidak bisa dicocokkan ke master data.');
        }

        // 1. Nama ternormalisasi persis
        $match = Item::where('normalized_name', $normalized)->first();
        if ($match) {
            $this->registerAlias($match, $nameRaw);

            return ['item' => $match, 'created' => false, 'matched_by' => 'exact', 'similarity' => 100.0];
        }

        // 2. Alias ternormalisasi
        $alias = ItemAlias::where('alias_normalized', $normalized)->first();
        if ($alias?->item) {
            $this->registerAlias($alias->item, $nameRaw);

            return ['item' => $alias->item, 'created' => false, 'matched_by' => 'alias', 'similarity' => 100.0];
        }

        // 3. Kemiripan nama (skip jika exactOnly=true untuk inline edit)
        if (! $exactOnly) {
            [$similar, $score] = $this->findSimilar($normalized);
            if ($similar) {
                $this->registerAlias($similar, $nameRaw);

                return ['item' => $similar, 'created' => false, 'matched_by' => 'similar', 'similarity' => $score];
            }
        }

        // 4. Buat item baru + nomor item otomatis
        $item = $this->createItem($displayName, $normalized, $unitId, $category, $spec);
        $this->registerAlias($item, $nameRaw);

        return ['item' => $item, 'created' => true, 'matched_by' => 'created', 'similarity' => null];
    }

    /** Nomor item otomatis berikutnya, format ITM-001, ITM-002, ... */
    public function nextCode(): string
    {
        $prefixLength = strlen(self::CODE_PREFIX) + 1; // +1 karena SUBSTRING 1-based

        $max = (int) DB::table('items')
            ->where('code', 'like', self::CODE_PREFIX.'%')
            ->lockForUpdate()
            ->selectRaw('MAX(CAST(SUBSTRING(code, ?) AS UNSIGNED)) AS max_seq', [$prefixLength])
            ->value('max_seq');

        $seq = $max + 1;

        do {
            $code = self::CODE_PREFIX.str_pad((string) $seq, self::CODE_PAD, '0', STR_PAD_LEFT);
            $seq++;
        } while (Item::withTrashed()->where('code', $code)->exists());

        return $code;
    }

    private function createItem(string $name, string $normalized, ?int $unitId, ?string $category, ?string $spec): Item
    {
        return DB::transaction(function () use ($name, $normalized, $unitId, $category, $spec) {
            // Bisa saja pengguna lain menyimpan item dengan nama sama lebih dulu.
            $existing = Item::where('normalized_name', $normalized)->lockForUpdate()->first();
            if ($existing) {
                return $existing;
            }

            $attempts = 0;

            while (true) {
                $attempts++;

                try {
                    return Item::create([
                        'code' => $this->nextCode(),
                        'name' => $name,
                        'normalized_name' => $normalized,
                        'unit_id' => $unitId ?? $this->defaultUnitId(),
                        'category' => $category ?: null,
                        'description' => $spec ?: null,
                        'is_active' => true,
                    ]);
                } catch (QueryException $e) {
                    // code bentrok (balapan antar proses): ulangi dengan nomor berikutnya
                    if ($attempts < 5 && $this->isDuplicateCode($e)) {
                        continue;
                    }

                    throw $e;
                }
            }
        });
    }

    private function defaultUnitId(): int
    {
        $id = Unit::where('is_active', true)->whereIn('code', ['PCS', 'PC', 'UNIT', 'SET'])->value('id')
            ?? Unit::where('is_active', true)->orderBy('id')->value('id');

        if (! $id) {
            throw new \RuntimeException('Master satuan (units) kosong: tidak bisa membuat item baru.');
        }

        return (int) $id;
    }

    /** @return array{0: Item|null, 1: float|null} */
    private function findSimilar(string $normalized): array
    {
        if (strlen($normalized) < self::SIMILARITY_MIN_LENGTH) {
            return [null, null];
        }

        $firstWord = Str::before($normalized, ' ');
        if (strlen($firstWord) < 3) {
            return [null, null];
        }

        $candidates = Item::where('normalized_name', 'like', $firstWord.'%')
            ->limit(300)
            ->get(['id', 'name', 'normalized_name']);

        $best = null;
        $bestScore = 0.0;

        foreach ($candidates as $candidate) {
            if (! $candidate->normalized_name) {
                continue;
            }

            $score = $this->similarity($normalized, $candidate->normalized_name);
            if ($score > $bestScore) {
                $bestScore = $score;
                $best = $candidate;
            }
        }

        if ($best && $bestScore >= self::SIMILARITY_THRESHOLD) {
            return [$best, round($bestScore, 2)];
        }

        return [null, null];
    }

    /** Kemiripan 0-100: nilai terbaik dari similar_text dan Levenshtein ternormalisasi. */
    private function similarity(string $a, string $b): float
    {
        if ($a === $b) {
            return 100.0;
        }

        similar_text($a, $b, $pct);

        $maxLen = max(strlen($a), strlen($b));
        $levPct = $maxLen > 0
            ? (1 - levenshtein($a, $b) / $maxLen) * 100
            : 0.0;

        return max((float) $pct, $levPct);
    }

    private function registerAlias(Item $item, string $aliasRaw): void
    {
        $alias = trim($aliasRaw);
        $normalized = self::normalizeName($alias);

        if ($normalized === '' || $normalized === $item->normalized_name) {
            return;
        }

        ItemAlias::firstOrCreate(
            ['alias_normalized' => $normalized],
            ['item_id' => $item->id, 'alias' => mb_substr($alias, 0, 255)]
        );
    }

    private function isDuplicateCode(QueryException $e): bool
    {
        return in_array((string) $e->getCode(), ['23000', '23505'], true)
            && str_contains(strtolower($e->getMessage()), 'items_code_unique');
    }

    /** Nama tampilan: spasi dirapikan, tanpa mengubah kapitalisasi/acronym asli. */
    private function displayName(string $name): string
    {
        return self::truncate(trim(preg_replace('/\s+/u', ' ', $name) ?? ''));
    }
}
