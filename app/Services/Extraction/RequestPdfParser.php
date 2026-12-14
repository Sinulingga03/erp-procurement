<?php

namespace App\Services\Extraction;

/**
 * Parser teks hasil `pdftotext -table` untuk Purchase Request / Purchase Requisition.
 *
 * Strategi dua lapis:
 * 1. Header (nomor PR, tanggal, vessel, pemesan) diekstrak via regex label.
 * 2. Tabel item diparsing dengan *sequence alignment* (dynamic programming)
 *    antara token baris (dipisah 2+ spasi) dan peran kolom hasil pembacaan
 *    baris header. Alignment ini tahan terhadap sel kosong (kolom Qty/ROB/App
 *    yang tidak diisi) karena setiap peran boleh dilewati dengan biaya kecil,
 *    dan tahan terhadap nama item yang terpecah karena spasi ganda (token
 *    tambahan di-merge ke peran yang sama).
 * 3. Baris lanjutan (tanpa nomor, mis. "IMPA: 190103") ditempel ke item sebelumnya.
 * 4. Baris kategori (mis. "02. Filtration - Lube Oil Filter") menjadi `category`.
 */
class RequestPdfParser
{
    /** Label kolom yang dikenali (urut bebas; pemilihan label terpanjang otomatis). */
    private const LABEL_ROLES = [
        'maker / model' => 'maker',
        'maker/model'   => 'maker',
        'part number'   => 'part_number',
        'item name'     => 'name',
        'item code'     => 'item_code',
        'item no.'      => 'item_code',
        'item no'       => 'item_code',
        'description'   => 'name',
        'nama barang'   => 'name',
        'keterangan'    => 'remark',
        'remarks'       => 'remark',
        'remark'        => 'remark',
        'quantity'      => 'qty',
        'satuan'        => 'unit',
        'brand'         => 'maker',
        'maker'         => 'maker',
        'qty'           => 'qty',
        'req qty'       => 'qty',
        'req'           => 'qty',
        'rob qty'       => 'rob_qty',
        'rob'           => 'rob_qty',
        'app qty'       => 'app_qty',
        'app'           => 'app_qty',
        'unit'          => 'unit',
        'no.'           => 'no',
        'uraian'        => 'name',
        'kode'          => 'item_code',
    ];

    private const KNOWN_UNITS = [
        'PCS', 'PC', 'UNIT', 'SET', 'ROLL', 'M', 'MT', 'MTR', 'KG', 'L', 'LTR',
        'BOX', 'PACK', 'PKG', 'BAG', 'EA', 'DUS', 'PAK', 'ITEM', 'LUSIN',
        'DRUM', 'CAN', 'BOTOL', 'PAIL', 'BTG', 'LBR', 'SHEET', 'TUBE', 'JOB',
    ];

    private const DOC_END_MARKERS = [
        'terms and condition',
        'proposed by',
        'acknowledged by',
        'approved by',
        'name & sign',
    ];

    private const PAGE_FOOTER_MARKERS = [
        'this is computer',
        'ghj suite',
        'phone:',
        'menara mth',
        'jl mt haryono',
        'page:',
    ];

    /**
     * @return array{
     *   header: array<string, mixed>,
     *   items: array<int, array<string, mixed>>,
     *   field_confidence: array<string, float>,
     *   doc_type: string|null
     * }
     */
    public function parse(string $text): array
    {
        $lines = array_map(fn ($l) => rtrim($l, "\r"), explode("\n", $text));

        $docType = $this->detectDocType($lines);
        $header = $this->extractHeader($lines, $docType);
        $items = match ($docType) {
            'deck_store_requisition' => $this->extractDeckStoreItems($lines),
            default => $this->extractTableItems($lines),
        };

        $fieldConfidence = [];
        foreach ($header as $key => $value) {
            $fieldConfidence[$key] = $value !== null && $value !== '' ? 0.95 : 0.0;
        }

        return [
            'header'           => $header,
            'items'            => $items,
            'field_confidence' => $fieldConfidence,
            'doc_type'         => $docType,
        ];
    }

    private function detectDocType(array $lines): ?string
    {
        foreach (array_slice($lines, 0, 20) as $line) {
            // pdftotext preserves the wide gap between words ("PURCHASE     REQUISITION"),
            // so collapse runs of spaces before matching document titles.
            $t = trim(preg_replace('/\s+/', ' ', trim($line)));
            if ($t === '') {
                continue;
            }
            if (stripos($t, 'PURCHASE REQUISITION') !== false) {
                return 'purchase_requisition';
            }
            if (stripos($t, 'PERMINTAAN PASOKAN TETAP') !== false) {
                return 'fixed_supply_requisition';
            }
            if (stripos($t, 'PURCHASE REQUEST') !== false) {
                return 'purchase_request';
            }
            if (stripos($t, 'PERMINTAAN STORE DECK') !== false
                || stripos($t, 'DECK STORE REQUISITION') !== false) {
                return 'deck_store_requisition';
            }
        }

        return null;
    }

    // ---------------------------------------------------------------- header

    /** @return array<string, mixed> */
    private function extractHeader(array $lines, ?string $docType = null): array
    {
        $header = [
            'request_number' => null,
            'request_date'   => null,
            'customer'       => null,
            'vessel'         => null,
            'ordered_by'     => null,
            'notes'          => null,
            'company'        => null,
        ];

        // Only scan the document header block (above the table / first item line).
        // Body lines carry "EXPIRY DATE", "DUE DATE", etc. which must not become request_date.
        $scanLimit = count($lines);
        foreach ($lines as $idx => $line) {
            if ($this->isFooter($line)) { $scanLimit = $idx; break; }
            if ($this->isSectionMarker($line)) { $scanLimit = $idx; break; }
            if (preg_match('/^\d{2}\.\s/', trim($line))) { $scanLimit = $idx; break; }
            if (preg_match('/^\s*\d{1,3}\s{2,}/', $line)) { $scanLimit = $idx; break; }
        }

        $patterns = [
            'request_number' => [
                '/(?:PR\s*No\.?|No\.?\s*PR|Request\s*No\.?|Nomor\s*Request|Req\.?\s*No\.?|Requisition\s*No\.?|MR\s*Number)\s*[:\-]\s*([A-Z0-9][A-Z0-9\/\.\-_]*)/i',
            ],
            'request_date' => [
                '/\bDate\s*:\s*(\d{1,2}\s+[A-Za-z]{3,9}\s+\d{4})/i',
                '/(?<![A-Za-z])(?:Tanggal|Date|Request\s*Date)\s*[:\-]\s*(\d{1,2}[\/\-\.]\d{1,2}[\/\-\.]\d{2,4})(?!\d)/i',
            ],
            'customer' => [
                '/(?:Customer|Pelanggan|Klien|Buyer|Kepada)\s*[:\-]\s*(.+)/i',
            ],
            'vessel' => [
                '/(?:Kapal|Vessel|Ship)\s*[:\-]\s*(.+)/i',
                '/Engine\s+Fixed\s+Supply\s+[^\r\n]*?-\s*([A-Z0-9\s]+?)(?:\s+Q\d|\s+20\d\d|$)/i',
            ],
            'ordered_by' => [
                '/(?:Order\s*By|Ordered\s*By|Dipesan\s*Oleh|Dibuat\s*Oleh|Diminta\s*Oleh)\s*[:\-]\s*(.+)/i',
            ],
            'notes' => [
                '/(?:Catatan|Notes)\s*[:\-]\s*(.+)/i',
            ],
            'company' => [
                '/([A-Z][A-Za-z\.\s&]*Sillo[A-Za-z\.\s&]*)/',
            ],
        ];

        for ($i = 0; $i < $scanLimit; $i++) {
            $line = $lines[$i];
            if (trim($line) === '') {
                continue;
            }
            // Revision / expiry / due date labels are not the request date.
            if (preg_match('/\b(?:REV|EXPIRY|DUE|VALIDITY|EXPIRATION)\b\s*:/i', $line)) {
                continue;
            }
            foreach ($patterns as $field => $regexes) {
                if ($header[$field] !== null) {
                    continue;
                }
                foreach ($regexes as $regex) {
                    if (preg_match($regex, $line, $m)) {
                        $val = $this->cleanValue($m[1] ?? '');
                        if ($val !== '') {
                            $header[$field] = $val;
                        }
                        break;
                    }
                }
            }
        }

        // Format Fixed Supply: pemesan dari blok tanda tangan
        $header['ordered_by'] ??= $this->findSignatory($lines, 'chief engineer');
        $header['ordered_by'] ??= $this->findSignatory($lines, 'master');

        if ($docType === 'deck_store_requisition') {
            $header['ordered_by'] ??= $this->findDeckSignatory($lines, 'chief officer');
            $header['ordered_by'] ??= $this->findDeckSignatory($lines, 'master');
        }

        if ($header['request_date']) {
            $header['request_date'] = $this->normalizeDate($header['request_date']);
        }

        return $header;
    }

    private function cleanValue(string $value): string
    {
        $value = preg_split('/\s{2,}/', trim($value))[0] ?? '';
        // Sisa kolom tetangga pada baris yang sama (mis. "PR/.../000210   Order By ...")
        $value = preg_replace('/\s+(Order\s*By|Email|Date|Telp|Phone)\b.*$/i', '', $value) ?? $value;

        return trim($value, " \t:-");
    }

    /** Cari nama pada tanda tangan "(Nama)" di atas jabatan tertentu. */
    private function findSignatory(array $lines, string $role): ?string
    {
        foreach ($lines as $i => $line) {
            if (stripos($line, $role) === false) {
                continue;
            }
            for ($j = $i - 1; $j >= max(0, $i - 4); $j--) {
                if (preg_match('/\(\s*([A-Za-z][A-Za-z\.\' ]{2,40})\s*\)/', $lines[$j], $m)) {
                    return trim($m[1]);
                }
            }
        }

        return null;
    }

    private function normalizeDate(string $date): string
    {
        $date = trim($date);
        foreach (['d F Y', 'j F Y', 'd M Y', 'j M Y', 'd/m/Y', 'd-m-Y', 'd.m.Y', 'Y-m-d', 'm/d/Y', 'j-M-y', 'd-M-y'] as $fmt) {
            $dt = \DateTime::createFromFormat('!' . $fmt, $date);
            if ($dt && $dt->format($fmt) === $date) {
                return $dt->format('Y-m-d');
            }
        }

        return $date;
    }

    /**
     * Nama pemesan pada blok tanda tangan "PERMINTAAN STORE DECK":
     * baris nama berdiri sendiri di atas baris jabatan ("Suryono" → "Chief Officer").
     */
    private function findDeckSignatory(array $lines, string $role): ?string
    {
        foreach ($lines as $i => $line) {
            if (stripos($line, $role) === false) {
                continue;
            }
            for ($j = $i - 1; $j >= max(0, $i - 4); $j--) {
                $candidate = trim($lines[$j]);
                if ($candidate === '' || stripos($candidate, 'name & sign') !== false) {
                    continue;
                }
                // Ambil kolom pertama (pemesan = kolom "Proposed By").
                $first = trim(preg_split('/\s{2,}/', $candidate)[0] ?? '');
                if (preg_match('/^[A-Za-z][A-Za-z\.\'\- ]{2,40}$/', $first)
                    && ! preg_match('/^(date|page|name|sign)$/i', $first)) {
                    return $first;
                }
            }
        }

        return null;
    }

    // ----------------------------------------------------------------- items

    /** @return array<int, array<string, mixed>> */
    private function extractTableItems(array $lines): array
    {
        $headerIndex = $this->findTableHeaderIndex($lines);
        if ($headerIndex === -1) {
            return [];
        }

        $headerInfo = $this->getRolesFromHeader($lines[$headerIndex]);
        $roles = $headerInfo['roles'];
        $rolePos = $headerInfo['pos'];
        if (empty($roles)) {
            return [];
        }

        // Phase 1: collect item blocks (first row + continuation lines)
        $blocks = []; // each: ['firstTokens'=>[], 'continuations'=>[][], 'category'=>?, 'lineNo'=>int]
        $category = null;
        $lineNo = 0;
        $inPageFooter = false;

        for ($i = $headerIndex + 1; $i < count($lines); $i++) {
            $line = $lines[$i];
            $trimmed = trim($line);
            if ($trimmed === '') {
                continue;
            }

            // Detect form feed (page break) — reset page-footer state and strip it
            if ($line[0] === "\f") {
                $inPageFooter = false;
                $line = substr($line, 1);
                $trimmed = trim($line);
                if ($trimmed === '') {
                    continue;
                }
            }

            // Inside a page-footer block: skip until next item row or doc-end
            if ($inPageFooter) {
                if ($this->isDocEnd($line)) {
                    break; // document ended
                }
                $tokens = $this->splitWithOffsets($line);
                if (!empty($tokens) && $this->isItemRowStart($tokens, $rolePos, $lineNo)) {
                    $inPageFooter = false; // new item row starts on this page
                } else {
                    continue; // still in footer block
                }
            }

            // Footer checks
            if ($this->isDocEnd($line)) {
                break; // Terms/Condition, Proposed By, etc. → end of document
            }
            if ($this->isPageFooter($line)) {
                $inPageFooter = true;
                continue; // enter page-footer skip mode
            }
            if ($this->isHeaderEcho($line)) {
                continue;
            }
            if ($this->isSectionMarker($line)) {
                $category = trim(preg_replace('/\s{2,}/', ' ', $this->stripTrailingNoise($line)));
                continue;
            }
            if (preg_match('/^\d{2}\.\s*(.+)$/', $trimmed, $m)) {
                $category = trim($m[1]);
                continue;
            }

            $tokens = $this->splitWithOffsets($line);
            if (empty($tokens)) {
                continue;
            }

            // Determine if this line starts a new item row
            if ($this->isItemRowStart($tokens, $rolePos, $lineNo)) {
                if ($lineNo > 0 && !empty($blocks)) {
                    // flush previous block
                    $blocks[count($blocks) - 1]['complete'] = true;
                }
                $lineNo++;
                $blocks[] = [
                    'firstTokens'   => $tokens,
                    'continuations' => [],
                    'category'      => $category,
                    'lineNo'        => $lineNo,
                    'complete'      => false,
                ];
            } else {
                // Continuation line → append to current block
                if (!empty($blocks)) {
                    $blocks[count($blocks) - 1]['continuations'][] = $tokens;
                }
            }
        }

        // Phase 2: derive detailPos (remark column x) from continuation lines
        $detailPos = $this->deriveDetailPos($blocks, $rolePos);
        $nameStart = $this->deriveNameStart($blocks, $rolePos);

        // Phase 3: build items from blocks
        $items = [];
        foreach ($blocks as $block) {
            $item = $this->buildItemFromBlock($block, $roles, $rolePos, $detailPos, $nameStart);
            if ($item !== null) {
                $items[] = $item;
            }
        }

        return $items;
    }

    /**
     * True iff line looks like a genuine item row:
     *  - leading token is 1-3 digit at left margin (pos <= 12, or < item_code pos)
     *  - number sequence matches expected (last+1) OR row has trailing qty/unit
     *    OR number is 1 (restart/new category/page)
     */
    private function isItemRowStart(array $tokens, array $rolePos, int $lineNo): bool
    {
        if (count($tokens) < 2) {
            return false;
        }
        if (! preg_match('/^\d{1,3}$/', $tokens[0]['text'])) {
            return false;
        }

        // Item numbers are printed in the left margin. Any digit run that starts
        // further right belongs to wrapped description text ("19 Dec 2026",
        // "15 MANUFACTIRE: ...") and must stay a continuation line.
        return $tokens[0]['pos'] <= 12;
    }

    /** Check if last tokens contain a qty (numeric) + unit (KNOWN_UNITS) */
    private function hasTrailingQtyUnit(array $tokens): bool
    {
        if (count($tokens) < 2) {
            return false;
        }
        // Line ends with a known unit → strong item row signal
        $last = end($tokens);
        if ($this->cleanUnit($last['text']) !== null) {
            return true;
        }
        // Explicit qty + unit (qty may be before the unit)
        $prev = prev($tokens);
        if ($prev !== false && $this->parseNumber($prev['text']) !== null) {
            return true;
        }
        return false;
    }

    /** Mode of first-token x among continuation lines (pos >= 15) */
    private function deriveDetailPos(array $blocks, array $rolePos): ?int
    {
        // Multi-column layouts (maker, part_number, rob_qty, app_qty declared in header)
        // must use the DP aligner. Return null to disable the heuristic path.
        $alignerRoles = array_intersect(['maker', 'rob_qty', 'app_qty', 'part_number'], array_keys($rolePos));
        if (!empty($alignerRoles)) {
            return null;
        }

        $nameStart = $rolePos['name'] ?? null;
        $qtyPos = $rolePos['qty'] ?? null;
        $lower = $nameStart !== null ? $nameStart + 2 : 15;
        $upper = $qtyPos !== null ? $qtyPos - 4 : PHP_INT_MAX;

        // A remark column appears as a token repeated at the same x on every item
        // row, between the name and qty columns (e.g. "Maker: Yongma, Tipe: ...").
        // Continuation x is NOT reliable here: wrapped name lines start inside the
        // name column (29) while the remark column starts at 81, so using them put
        // "Maker: ..." back into the item name and left remark empty.
        $rowPositions = [];
        $alignerRoles = array_intersect(['maker', 'rob_qty', 'app_qty', 'part_number'], array_keys($rolePos));
        foreach ($blocks as $block) {
            foreach ($block['firstTokens'] as $k => $token) {
                if ($k === 0) {
                    continue;
                }
                if ($token['pos'] > $lower && $token['pos'] < $upper) {
                    $rowPositions[] = $token['pos'];
                }
            }
        }
        if (empty($alignerRoles) && count($rowPositions) >= 2) {
            $counts = array_count_values($rowPositions);
            arsort($counts);
            $pos = (int) array_key_first($counts);
            if ($counts[$pos] >= 2 && ($nameStart === null || $pos > $nameStart + 8)) {
                return $pos;
            }
        }

        // Single-row tables cannot establish a repeated token-position mode.
        // In that case, use the first text token immediately before the trailing
        // qty/unit pair as the remark start when it is clearly to the right of
        // the name column. The Remark header is often right-aligned and can sit
        // far to the right of the actual remark text (notably compact PR forms).
        $remarkPos = $rolePos['remark'] ?? null;
        if ($remarkPos !== null && $qtyPos !== null && $nameStart !== null) {
            foreach ($blocks as $block) {
                $tokens = $block['firstTokens'];
                if (! $this->hasTrailingQtyUnit($tokens)) {
                    continue;
                }
                $lastTextIndex = count($tokens) - 3;
                if ($lastTextIndex < 2 || ! isset($tokens[$lastTextIndex])) {
                    continue;
                }
                $candidate = $tokens[$lastTextIndex]['pos'];
                if ($candidate > $nameStart + 8 && $candidate < $qtyPos - 4) {
                    return $candidate;
                }
            }
        }

        // Fallback: declared Remark header position (its label is right-aligned in
        // the cell, so it sits a few characters past the data start).
        if ($remarkPos !== null && $remarkPos > $lower && $remarkPos < $upper) {
            return $remarkPos;
        }

        $positions = [];
        foreach ($blocks as $block) {
            foreach ($block['continuations'] as $cont) {
                if (!empty($cont)) {
                    $p = $cont[0]['pos'];
                    if ($p >= 15) {
                        $positions[] = $p;
                    }
                }
            }
        }
        if (count($positions) < 2) {
            return null;
        }
        // Mode
        $counts = array_count_values($positions);
        arsort($counts);
        return (int) array_key_first($counts);
    }

    /** Data name column start: mode of the first non-code token pos in item rows */
    private function deriveNameStart(array $blocks, array $rolePos): ?int
    {
        $positions = [];
        $itemCodePos = $rolePos['item_code'] ?? 10;
        foreach ($blocks as $block) {
            $tokens = $block['firstTokens'];
            if (count($tokens) < 3) continue;
            // token 0 = no, token 1 = maybe item_code
            $idx = 1;
            if ($tokens[1]['pos'] >= $itemCodePos - 2 && $this->looksLikeItemCode($tokens[1]['text'])) {
                $idx = 2; // item_code present
            }
            if (isset($tokens[$idx])) {
                $positions[] = $tokens[$idx]['pos'];
            }
        }
        if (empty($positions)) return null;
        $counts = array_count_values($positions);
        arsort($counts);
        return (int) array_key_first($counts);
    }

    private function looksLikeItemCode(string $text): bool
    {
        return (bool) preg_match('/^[A-Z0-9][A-Z0-9\-\/\.]{2,}$/i', $text) && preg_match('/\d/', $text);
    }

    /** Build item from a collected block (firstTokens + continuations) */
    private function buildItemFromBlock(array $block, array $roles, array $rolePos, ?int $detailPos, ?int $nameStart): ?array
    {
        $firstTokens = $block['firstTokens'];
        $continuations = $block['continuations'];
        $category = $block['category'];
        $lineNo = $block['lineNo'];

        if (count($firstTokens) < 2) return null;

        // No second column detected (single-line rows): fall back to the DP aligner,
        // which handles multi-column layouts with empty cells (ROB/Req/App).
        if ($detailPos === null) {
            $item = $this->buildItemFromTokens($firstTokens, $roles, $lineNo, $category, $rolePos);
            if ($item === null) {
                return null;
            }
            foreach ($continuations as $cont) {
                $this->appendContinuation($item, $cont);
            }
            return $item;
        }

        // Peel trailing qty + unit
        $qty = null;
        $unit = null;
        $coreTokens = $firstTokens;
        if ($this->hasTrailingQtyUnit($firstTokens)) {
            $unitToken = array_pop($coreTokens);
            $qtyToken  = array_pop($coreTokens);
            $unit = $this->cleanUnit($unitToken['text']);
            $qty  = $this->parseNumber($qtyToken['text']);
        }

        // Unit rescue: the real unit may sit on the next line (continuation) while
        // the header word "Unit" stays aligned with the qty on the item row.
        // If we got "Unit" (header echo) or no unit, look for a known unit token
        // at the unit column in the continuation lines.
        if ($unit === null || strtolower($unit) === 'unit') {
            $unitPos = $rolePos['unit'] ?? null;
            foreach ($continuations as $ci => $cont) {
                if (empty($cont)) continue;
                $lastIdx = count($cont) - 1;
                $last = $cont[$lastIdx];
                if ($unitPos !== null && $last['pos'] < $unitPos - 4) continue;
                $alt = $this->cleanUnit($last['text']);
                if ($alt === null || strtolower($alt) === 'unit') continue;
                $unit = $alt;
                array_splice($continuations[$ci], $lastIdx, 1);
                if (empty($continuations[$ci])) {
                    unset($continuations[$ci]);
                }
                $continuations = array_values($continuations);
                break;
            }
        }

        // Split coreTokens into no, item_code, name, remark (if detailPos known)
        $no = (int) $coreTokens[0]['text'];
        $idx = 1;
        $itemCode = null;
        if (isset($coreTokens[1]) && $this->looksLikeItemCode($coreTokens[1]['text']) && $coreTokens[1]['pos'] <= ($rolePos['name'] ?? 50) + 2) {
            $itemCode = $coreTokens[1]['text'];
            $idx = 2;
        }

        // Remaining tokens: name + remark
        $nameTokens = [];
        $remarkTokens = [];

        // Determine effective detailPos for this block. If global detailPos puts all
        // first-row tokens into name, try to infer a local split from the first row itself
        // (e.g. item 38 has a second column at pos 76 while header label sits at 108).
        $blockDetailPos = $detailPos;
        $qtyPos = $rolePos['qty'] ?? null;
        if ($detailPos !== null && $nameStart !== null && $detailPos > $nameStart + 8) {
            $hasRemarkInFirst = false;
            for ($j = $idx; $j < count($coreTokens); $j++) {
                if ($coreTokens[$j]['pos'] >= $detailPos - 2) { $hasRemarkInFirst = true; break; }
            }
            if (! $hasRemarkInFirst && $qtyPos !== null && isset($coreTokens[$idx])) {
                $firstNamePos = $coreTokens[$idx]['pos'];
                for ($j = $idx + 1; $j < count($coreTokens); $j++) {
                    if ($coreTokens[$j]['pos'] > $firstNamePos + 20 && $coreTokens[$j]['pos'] < $qtyPos - 4) {
                        $blockDetailPos = $coreTokens[$j]['pos'];
                        break;
                    }
                }
            }
        }

        if ($blockDetailPos !== null && $nameStart !== null && $blockDetailPos > $nameStart + 8) {
            // Has a distinct remark column
            for ($j = $idx; $j < count($coreTokens); $j++) {
                if ($coreTokens[$j]['pos'] >= $blockDetailPos - 2) {
                    $remarkTokens[] = $coreTokens[$j]['text'];
                } else {
                    $nameTokens[] = $coreTokens[$j]['text'];
                }
            }
        } else {
            // No separate remark column → all remaining go to name
            for ($j = $idx; $j < count($coreTokens); $j++) {
                $nameTokens[] = $coreTokens[$j]['text'];
            }
        }

        $nameRaw = trim(implode(' ', $nameTokens));
        if ($nameRaw === '') return null;

        // Keep description continuations with the item name; other wrapped text is remark.
        $detailTokens = [];
        foreach ($continuations as $cont) {
            // Split continuation tokens by blockDetailPos (not just first token's pos)
            $nameCont = [];
            $detailCont = [];
            foreach ($cont as $token) {
                if ($blockDetailPos !== null && $token['pos'] >= $blockDetailPos - 2) {
                    $detailCont[] = $token['text'];
                } else {
                    $nameCont[] = $token['text'];
                }
            }
            if (!empty($nameCont)) {
                $nameRaw .= ' ' . trim(implode(' ', $nameCont));
            }
            if (!empty($detailCont)) {
                $detailTokens[] = trim(implode(' ', $detailCont));
            }
        }
        $fullRemark = trim(implode(' ', array_merge($remarkTokens, $detailTokens)));

        // Spec = full remark (includes maker, part, serial, expiry, etc.)
        $spec = $fullRemark !== '' ? $fullRemark : null;
        $remark = $fullRemark !== '' ? $fullRemark : null;

        // Confidence
        $confidence = $this->scoreConfidence($qty, $unit, $itemCode);
        if ($fullRemark !== '') $confidence = min(0.98, $confidence + 0.05);

        return [
            'line_no'     => $lineNo,
            'name_raw'    => $nameRaw,
            'quantity'    => $qty,
            'unit'        => $unit,
            'spec'        => $spec,
            'confidence'  => $confidence,
            'item_code'   => $itemCode,
            'maker'       => null,
            'part_number' => null,
            'rob_qty'     => null,
            'app_qty'     => null,
            'category'    => $category,
            'remark'      => $remark,
        ];
    }

    private function isFooter(string $line): bool
    {
        return $this->isDocEnd($line) || $this->isPageFooter($line);
    }

    /** Penanda akhir dokumen (blok tanda tangan / T&C). */
    private function isDocEnd(string $line): bool
    {
        $lower = $this->normalizeFooterText($line);
        foreach (self::DOC_END_MARKERS as $marker) {
            if (str_contains($lower, $marker)) {
                return true;
            }
        }

        return false;
    }

    /** Penanda footer halaman (nomor halaman, alamat perusahaan, dsb). */
    private function isPageFooter(string $line): bool
    {
        // pdftotext kerap meregangkan huruf footer ("P  age:  3  o  f  3"),
        // jadi bandingkan pada versi yang spasinya sudah dikuncupkan.
        $lower = $this->normalizeFooterText($line);
        foreach (self::PAGE_FOOTER_MARKERS as $marker) {
            if (str_contains($lower, $marker)) {
                return true;
            }
        }

        // Nomor halaman ("Page 1 of 3", "P age: 1 o f 3")
        if (preg_match('/^p\s*age\s*:?\s*\d+\s*o\s*f\s*\d+$/i', $lower)) {
            return true;
        }

        return false;
    }

    private function normalizeFooterText(string $line): string
    {
        return strtolower(preg_replace('/\s+/', ' ', trim($line)));
    }

    private function isDeckFooter(string $line): bool
    {
        $trim = trim($line);
        if ($trim === '') {
            return false;
        }
        // "Page 1 of 2"
        if (preg_match('/^page\s+\d+\s+of\s+\d+$/i', $trim)) {
            return true;
        }
        // Page 2 signature block
        if (stripos($trim, 'filled by superintendent') !== false) {
            return true;
        }
        return $this->isFooter($line);
    }

    private function isDeckHeaderEcho(string $line): bool
    {
        $text = trim(preg_replace('/\s+/', ' ', $line));
        if ($text === '') {
            return false;
        }
        // "Number Qty Qty", "Part Number", "ROB Req App Unit", etc.
        return (bool) preg_match('/^(number|part\s*number|qty|rob|req|app|unit)(\s+(qty|rob|req|app|unit))*$/i', $text);
    }

    private function deckColumnBounds(array $pos): array
    {
        // Ambil posisi start label dari header; urutkan.
        $order = ['no', 'name', 'maker', 'part_number', 'unit', 'rob_qty', 'qty', 'app_qty', 'remark'];
        $bounds = [];
        foreach ($order as $role) {
            if (isset($pos[$role])) {
                $bounds[$role] = $pos[$role];
            }
        }
        return $bounds;
    }

    private function splitIntoColumns(string $line, array $bounds): array
    {
        // Tokens with horizontal offsets (same as splitWithOffsets)
        $tokens = $this->splitWithOffsets($line);
        if (empty($tokens)) {
            return [];
        }

        // Ordered columns excluding 'no'
        $cols = [];
        foreach ($bounds as $role => $start) {
            if ($role !== 'no') {
                $cols[$role] = $start;
            }
        }
        $colNames = array_keys($cols);

        $result = array_fill_keys(array_keys($bounds), '');

        foreach ($tokens as $tok) {
            $text = $tok['text'];
            $p = $tok['pos'];

            // "no" only for leading small int at far left
            if (preg_match('/^\d{1,3}$/', $text) && $p < ($bounds['name'] ?? 20)) {
                $result['no'] = $text;
                continue;
            }

            // Prefer the rightmost column starting at/just before the token,
            // else the nearest column (handles slightly shifted detail lines).
            $best = null;
            $bestStart = -1;
            foreach ($cols as $role => $start) {
                if ($start <= $p + 3 && $start > $bestStart) {
                    $best = $role;
                    $bestStart = $start;
                }
            }

            if ($best === null) {
                $bestDist = PHP_INT_MAX;
                foreach ($cols as $role => $start) {
                    $dist = abs($p - $start);
                    if ($dist < $bestDist) {
                        $best = $role;
                        $bestDist = $dist;
                    }
                }
            }

            if ($best !== null) {
                $result[$best] = trim($result[$best] . ' ' . $text);
            } else {
                // Fallback to 'name' if before maker, else 'remark'
                $nameStart = $bounds['name'] ?? 0;
                $makerStart = $bounds['maker'] ?? PHP_INT_MAX;
                if ($p < $makerStart) {
                    $result['name'] = trim($result['name'] . ' ' . $text);
                } else {
                    $result['remark'] = trim($result['remark'] . ' ' . $text);
                }
            }
        }

        return $result;
    }

    private function normalizeDeckDetail(string $text): string
    {
        $t = trim(preg_replace('/\s+/', ' ', $text));
        $t = preg_replace('/\s*:\s*/', ': ', $t);
        return $t;
    }

    /** @return array<int, array<string, mixed>> */
    private function extractDeckStoreItems(array $lines): array
    {
        $headerIndex = $this->findTableHeaderIndex($lines);
        if ($headerIndex === -1) {
            return [];
        }
        $info = $this->getRolesFromHeader($lines[$headerIndex]);
        $bounds = $this->deckColumnBounds($info['pos']);
        if (! isset($bounds['unit'])) {
            return [];
        }

        $items = [];
        $pending = null; // group header awaiting its numeric row
        $lineNo = 0;

        for ($i = $headerIndex + 1; $i < count($lines); $i++) {
            $line = $lines[$i];
            if (trim($line) === '') {
                continue;
            }
            if ($this->isDeckFooter($line)) {
                break;
            }
            if ($this->isDeckHeaderEcho($line)) {
                continue;
            }

            $cells = $this->splitIntoColumns($line, $bounds);
            $text = trim(preg_replace('/\s+/', ' ', $line));
            if ($text === '') {
                continue;
            }

            // Stray line number only (e.g. "2" printed below table)
            if (preg_match('/^\d{1,3}$/', $text)) {
                continue;
            }

            $nameCell   = trim($cells['name'] ?? '');
            $unitCell   = trim($cells['unit'] ?? '');
            $robCell    = trim($cells['rob_qty'] ?? '');
            $reqCell    = trim($cells['qty'] ?? '');
            $appCell    = trim($cells['app_qty'] ?? '');
            $remarkCell = trim($cells['remark'] ?? '');
            $makerCell  = trim($cells['maker'] ?? '');

            $hasNumbers = $unitCell !== ''
                || preg_match('/^-?\d+([.,]\d+)?$/', $reqCell)
                || preg_match('/^-?\d+([.,]\d+)?$/', $appCell)
                || preg_match('/^-?\d+([.,]\d+)?$/', $robCell);

            if (! $hasNumbers) {
                // Detail line ("Merek : ...") or group header
                if (str_contains($text, ':')) {
                    $detail = $this->normalizeDeckDetail($text);
                    if ($pending !== null) {
                        $pending['spec'][] = $detail;
                    } elseif (! empty($items)) {
                        $last =& $items[count($items) - 1];
                        $last['spec'] = trim(($last['spec'] ?? '') . '; ' . $detail, '; ');
                        unset($last);
                    }
                } else {
                    $pending = ['name' => $text, 'spec' => [], 'maker' => null];
                }
                continue;
            }

            // Numeric row → commit an item
            $name = $nameCell;
            $spec = [];
            if ($pending !== null) {
                $name = $pending['name'];
                $spec = $pending['spec'];
                if ($nameCell !== '') {
                    $spec[] = $this->normalizeDeckDetail($nameCell);
                }
                if ($makerCell === '' && $pending['maker'] !== null) {
                    $makerCell = $pending['maker'];
                }
            } elseif (str_contains($nameCell, ':')) {
                // No pending group; nameCell is a detail — keep as name fallback
                // (parser downstream will move detail to spec if needed)
            }

            if ($name === '') {
                $pending = null;
                continue;
            }

            $quantity = $this->parseNumber($reqCell);
            $robQty   = $this->parseNumber($robCell);
            $appQty   = $this->parseNumber($appCell);
            $unit     = $this->cleanUnit($unitCell);
            $remark   = $remarkCell ?: null;

            $specParts = $spec;
            if ($makerCell) {
                $specParts[] = 'Maker: ' . $makerCell;
            }
            if ($robQty !== null) {
                $specParts[] = 'ROB: ' . $robQty;
            }
            if ($appQty !== null) {
                $specParts[] = 'App: ' . $appQty;
            }

            $items[] = [
                'line_no'     => ++$lineNo,
                'name_raw'    => $name,
                'quantity'    => $quantity ?? 1,
                'unit'        => $unit,
                'spec'        => $specParts ? implode('; ', $specParts) : null,
                'confidence'  => $this->scoreConfidence($quantity, $unit, null),
                'item_code'   => null,
                'maker'       => $makerCell ?: null,
                'part_number' => null,
                'rob_qty'     => $robQty,
                'app_qty'     => $appQty,
                'category'    => null,
                'remark'      => $remark,
            ];

            $pending = null;
        }

        return $items;
    }

    private function isHeaderEcho(string $line): bool
    {
        $tokens = $this->splitBySpaces($line);
        if (empty($tokens) || count($tokens) > 4) {
            return false;
        }

        return preg_match('/^(qty|rob|req|app|unit|amount|total)$/i', implode('', $tokens)) === 1;
    }

    private function isSectionMarker(string $line): bool
    {
        $lower = strtolower($line);

        return str_contains($lower, 'additional items')
            || str_contains($lower, 'item tambahan')
            || str_contains($lower, 'additional item');
    }

    private function stripTrailingNoise(string $line): string
    {
        return preg_replace('/\s{2,}.*$/', '', $line) ?? $line;
    }

    private function findTableHeaderIndex(array $lines): int
    {
        foreach ($lines as $i => $line) {
            $lower = strtolower($line);
            $hits = count($this->labelMatches($line));
            if ($hits >= 3
                && (str_contains($lower, 'item name') || str_contains($lower, 'description') || str_contains($lower, 'nama barang') || str_contains($lower, 'uraian'))) {
                return $i;
            }
        }

        return -1;
    }

    /**
     * Cari kemunculan label kolom pada satu baris (non-overlap, dari kiri).
     *
     * @return array<int, array{role: string, label: string, pos: int}>
     */
    private function labelMatches(string $line): array
    {
        $labels = array_keys(self::LABEL_ROLES);
        usort($labels, fn ($a, $b) => strlen($b) <=> strlen($a));

        $pattern = '/(?<![A-Za-z])(' . implode('|', array_map(fn ($l) => preg_quote($l, '/'), $labels)) . ')(?![A-Za-z])/i';
        if (! preg_match_all($pattern, $line, $m, PREG_OFFSET_CAPTURE)) {
            return [];
        }

        $matches = [];
        foreach ($m[0] as $hit) {
            $label = strtolower(preg_replace('/\s+/', ' ', $hit[0]));
            $matches[] = [
                'role'  => self::LABEL_ROLES[$label] ?? 'remark',
                'label' => $label,
                'pos'   => $hit[1],
            ];
        }

        return $matches;
    }

    /**
     * Urutan peran kolom dan posisi awal horizontal pada baris header.
     *
     * @return array{roles: array<int, string>, pos: array<string, int>}
     */
    private function getRolesFromHeader(string $headerLine): array
    {
        $matches = $this->labelMatches($headerLine);
        usort($matches, fn ($a, $b) => $a['pos'] <=> $b['pos']);

        $roles = [];
        $pos = [];
        foreach ($matches as $m) {
            if (! in_array($m['role'], $roles, true)) {
                $roles[] = $m['role'];
                $pos[$m['role']] = $m['pos'];
            }
        }

        if (! in_array('no', $roles, true)) {
            array_unshift($roles, 'no');
            $pos['no'] = 0;
        }
        if (! in_array('name', $roles, true)) {
            array_splice($roles, 1, 0, ['name']);
            $pos['name'] = $pos['no'] + 5;
        }

        return ['roles' => $roles, 'pos' => $pos];
    }

    /** Split baris dengan 2+ spasi menjadi token + offset horizontal.
     *
     * @return array<int, array{text: string, pos: int}>
     */
    private function splitWithOffsets(string $line): array
    {
        // Handle cases where the item index is separated by single space from name at start of line (e.g. "1 Lube Filter" or "1 Air Filter")
        if (preg_match('/^\s*(\d{1,3})\s+([A-Za-z].*)$/', $line, $m, PREG_OFFSET_CAPTURE)) {
            $numText = $m[1][0];
            $numOffset = $m[1][1];
            $restText = $m[2][0];
            $restOffset = $m[2][1];

            $tokens = [
                ['text' => $numText, 'pos' => $numOffset],
            ];

            $parts = preg_split('/\s{2,}/', $restText, -1, PREG_SPLIT_OFFSET_CAPTURE);
            if ($parts !== false) {
                foreach ($parts as $p) {
                    $trimmed = trim($p[0]);
                    if ($trimmed !== '') {
                        $tokens[] = [
                            'text' => $trimmed,
                            'pos'   => $restOffset + $p[1],
                        ];
                    }
                }
            }

            return $tokens;
        }

        $parts = preg_split('/\s{2,}/', $line, -1, PREG_SPLIT_OFFSET_CAPTURE);
        if ($parts === false) {
            return [];
        }

        $tokens = [];
        foreach ($parts as $p) {
            $trimmed = trim($p[0]);
            if ($trimmed !== '') {
                $tokens[] = [
                    'text' => $trimmed,
                    'pos'   => $p[1],
                ];
            }
        }

        return $tokens;
    }

    /** Split baris dengan 2+ spasi menjadi token teks saja. */
    private function splitBySpaces(string $line): array
    {
        return array_values(array_filter(preg_split('/\s{2,}/', trim($line)), fn ($t) => trim($t) !== ''));
    }

    // --------------------------------------------------------- item mapping

    /** @return array<string, mixed>|null */
    private function buildItemFromTokens(array $tokenTuples, array $roles, int $lineNo, ?string $category, array $rolePos = []): ?array
    {
        if (count($tokenTuples) < 2) {
            return null;
        }

        $assigned = $this->alignTokensToRoles($tokenTuples, $roles, $rolePos);

        $name = trim($assigned['name'] ?? '');
        if ($name === '') {
            return null;
        }

        $quantity = $this->parseNumber($assigned['qty'] ?? null);
        $robQty = $this->parseNumber($assigned['rob_qty'] ?? null);
        $appQty = $this->parseNumber($assigned['app_qty'] ?? null);
        $unit = $this->cleanUnit($assigned['unit'] ?? null);
        $itemCode = $assigned['item_code'] ?? null;
        $maker = $assigned['maker'] ?? null;
        $part = $assigned['part_number'] ?? null;
        $remark = $assigned['remark'] ?? null;

        $specParts = [];
        if ($maker) {
            $specParts[] = 'Maker: ' . $maker;
        }
        if ($part) {
            $specParts[] = 'Part: ' . $part;
        }
        if ($robQty !== null) {
            $specParts[] = 'ROB: ' . $robQty;
        }
        if ($appQty !== null) {
            $specParts[] = 'App: ' . $appQty;
        }
        if ($remark) {
            $specParts[] = $remark;
        }

        return [
            'line_no'     => $lineNo,
            'name_raw'    => $name,
            'quantity'    => $quantity,
            'unit'        => $unit,
            'spec'        => $specParts ? implode('; ', $specParts) : null,
            'confidence'  => $this->scoreConfidence($quantity, $unit, $itemCode),
            'item_code'   => $itemCode,
            'maker'       => $maker,
            'part_number' => $part,
            'rob_qty'     => $robQty,
            'app_qty'     => $appQty,
            'category'    => $category,
            'remark'      => $remark,
        ];
    }

    /**
     * Sequence alignment dinamis: token baris ↔ peran kolom.
     * Menggabungkan kecocokan tipe dan jarak horizontal ke posisi label header.
     *
     * @param  array<int, array{text: string, pos: int}>  $tokenTuples
     * @param  array<int, string>  $roles
     * @param  array<string, int>  $rolePos
     * @return array<string, string>
     */
     private function alignTokensToRoles(array $tokenTuples, array $roles, array $rolePos = []): array
    {
        $n = count($tokenTuples);
        $m = count($roles);
        $INF = 1e9;

        $dp = array_fill(0, $m + 1, array_fill(0, $n + 1, $INF));
        $back = array_fill(0, $m + 1, array_fill(0, $n + 1, null));
        $dp[0][0] = 0.0;

        for ($j = 1; $j <= $m; $j++) {
            $role = $roles[$j - 1];
            $expectedPos = $rolePos[$role] ?? null;

            for ($i = 0; $i <= $n; $i++) {
                // (a) peran ini kosong (sel kosong di PDF)
                if ($dp[$j - 1][$i] + $this->skipCost($role) < $dp[$j][$i]) {
                    $dp[$j][$i] = $dp[$j - 1][$i] + $this->skipCost($role);
                    $back[$j][$i] = ['skip', $j - 1, $i];
                }
                if ($i === 0) {
                    continue;
                }
                $tok = $tokenTuples[$i - 1]['text'];
                $actualPos = $tokenTuples[$i - 1]['pos'];

                // (b) assign token ke peran
                $typeCost = $this->cellCost($tok, $role);
                $posCost = 0.0;
                if ($expectedPos !== null && $typeCost < 100.0) {
                    $dist = abs($actualPos - $expectedPos);
                    $posCost = min(5.0, $dist * 0.1);
                }
                $totalCost = $typeCost + $posCost;

                if ($typeCost < $INF && $dp[$j - 1][$i - 1] + $totalCost < $dp[$j][$i]) {
                    $dp[$j][$i] = $dp[$j - 1][$i - 1] + $totalCost;
                    $back[$j][$i] = ['assign', $j - 1, $i - 1];
                }
                // (c) merge token ke peran yang sama — disabled (let positional + type decide)
                if (false && $this->canMerge($tok, $role) && $dp[$j][$i - 1] + 0.6 < $dp[$j][$i]) {
                    $dp[$j][$i] = $dp[$j][$i - 1] + 0.6;
                    $back[$j][$i] = ['merge', $j, $i - 1];
                }
            }
        }

        // Token sisa yang tak terpakai → biaya kecil
        $bestJ = $m;
        $bestCost = $dp[$m][$n];
        for ($j = 0; $j < $m; $j++) {
            $c = $dp[$j][$n] + ($m - $j) * 0.4;
            if ($c < $bestCost) {
                $bestCost = $c;
                $bestJ = $j;
            }
        }

        $assigned = [];
        $j = $bestJ;
        $i = $n;
        while ($j > 0 && $i >= 0) {
            $b = $back[$j][$i];
            if ($b === null) {
                $j--;
                continue;
            }
            if ($b[0] === 'assign') {
                $this->pushAssignment($assigned, $roles[$j - 1], $tokenTuples[$i - 1]['text']);
            } elseif ($b[0] === 'merge') {
                $this->pushAssignment($assigned, $roles[$j - 1], $tokenTuples[$i - 1]['text'], true);
            }
            [$j, $i] = [$b[1], $b[2]];
        }

        foreach ($assigned as $role => $value) {
            $assigned[$role] = trim($value);
        }

        return $assigned;
    }

    private function pushAssignment(array &$assigned, string $role, string $token, bool $prepend = false): void
    {
        if (! isset($assigned[$role])) {
            $assigned[$role] = trim($token);

            return;
        }
        $assigned[$role] = $prepend
            ? trim($token) . ' ' . $assigned[$role]
            : $assigned[$role] . ' ' . trim($token);
    }

    private function skipCost(string $role): float
    {
        return match ($role) {
            'no'    => 3.0,
            'name'  => 2.5,
            'unit'  => 2.0,
            'qty'   => 1.5,
            default => 0.8,
        };
    }

    private function canMerge(string $token, string $role): bool
    {
        if (! in_array($role, ['name', 'remark', 'maker'], true)) {
            return false;
        }

        return in_array($this->tokenType($token), ['TEXT', 'CODE'], true);
    }

    /** Biaya pencocokan token ke peran. */
    private function cellCost(string $token, string $role): float
    {
        $t = $this->tokenType($token);
        $len = strlen($token);
        $isUnitWord = $t === 'UNIT';

        switch ($role) {
            case 'no':
                return $t === 'INT' && $len <= 3 ? 0.0 : 1000.0;

            case 'item_code':
                if (($t === 'INT' || $t === 'CODE') && $len >= 4) {
                    return 0.0;
                }

                return $isUnitWord ? 1000.0 : 3.0;

            case 'part_number':
                if (($t === 'INT' || $t === 'CODE') && $len >= 3) {
                    return 0.0;
                }
                if ($t === 'TEXT' && $len >= 3) {
                    return 1.5;
                }

                return 4.0;

            case 'qty':
            case 'rob_qty':
            case 'app_qty':
                if ($t === 'DEC') {
                    return 0.0;
                }
                if ($t === 'INT') {
                    // angka panjang lebih mungkin part number daripada qty
                    return $len <= 5 ? 0.0 : 8.0;
                }

                return 1000.0;

            case 'unit':
                return $isUnitWord ? 0.0 : 1000.0;

            case 'name':
                if ($t === 'TEXT') {
                    return 0.0;
                }
                if ($t === 'CODE') {
                    return 2.0;
                }

                return 6.0;

            case 'maker':
                if ($isUnitWord) {
                    return 6.0;
                }

                return $t === 'TEXT' ? 0.0 : 2.0;

            case 'remark':
                if ($isUnitWord) {
                    return 8.0;
                }

                return in_array($t, ['TEXT', 'CODE'], true) ? 0.0 : 1000.0;
        }

        return 1.0;
    }

    private function tokenType(string $token): string
    {
        $token = trim($token);
        if ($token === '') {
            return 'EMPTY';
        }
        if (preg_match('/^\d+$/', $token)) {
            return 'INT';
        }
        if (preg_match('/^\d+[.,]\d+$/', $token)) {
            return 'DEC';
        }
        if (preg_match('/^[A-Za-z]{1,6}$/', $token) && in_array(strtoupper($token), self::KNOWN_UNITS, true)) {
            return 'UNIT';
        }
        if (preg_match('/^[A-Za-z0-9][A-Za-z0-9\.\-\/\+_#]*$/', $token)
            && preg_match('/\d/', $token)
            && strlen($token) >= 4) {
            return 'CODE';
        }

        return 'TEXT';
    }

    private function cleanUnit(?string $unit): ?string
    {
        if ($unit === null) {
            return null;
        }
        $unit = trim($unit);
        if ($unit === '' || ! preg_match('/^[A-Za-z]{1,6}$/', $unit)) {
            return null;
        }

        return ucfirst(strtolower($unit));
    }

    private function appendContinuation(array &$item, array $tokenTuples): void
    {
        $tokens = is_array($tokenTuples[0] ?? null)
            ? array_column($tokenTuples, 'text')
            : $tokenTuples;
        $text = trim(implode(' ', $tokens));
        if ($text === '') {
            return;
        }

        // Heuristic: continuation lines that look like detail metadata (serial no, manufacturer, capacity, expiry, etc.)
        // or IMPA/PART/MODEL/TYPE/MATERIAL prefixes → route to spec, not name.
        $isSpecMarker = (bool) preg_match('/^(IMPA|PART|P\/N|MODEL|TYPE|MATERIAL)\b/i', $text);
        $isDetailMeta = (bool) preg_match('/\b(S\/N|SN|MANUFACTURER|MANUFACTURE|CAPACITY|EXPIRY|RESOLUTION|RANGE)\b\s*[:\/]/i', $text);
        $nameAlreadyLong = mb_strlen($item['name_raw']) >= 120;

        if ($isSpecMarker || $isDetailMeta || $nameAlreadyLong) {
            $item['spec'] = $item['spec'] ? $item['spec'] . '; ' . $text : $text;
            return;
        }

        $item['name_raw'] = rtrim($item['name_raw']) . ' ' . $text;
    }

    private function parseNumber(?string $value): ?float
    {
        if ($value === null) {
            return null;
        }
        $value = trim($value);
        if ($value === '' || ! preg_match('/^-?\d+(?:[.,]\d+)?$/', $value)) {
            return null;
        }

        return (float) str_replace(',', '.', $value);
    }

    private function scoreConfidence(?float $quantity, ?string $unit, ?string $itemCode): float
    {
        $score = 0.4;
        if ($quantity !== null) {
            $score += 0.25;
        }
        if ($unit !== null && $unit !== '') {
            $score += 0.2;
        }
        if ($itemCode !== null && $itemCode !== '') {
            $score += 0.1;
        }

        return round(min(0.98, $score), 2);
    }
}