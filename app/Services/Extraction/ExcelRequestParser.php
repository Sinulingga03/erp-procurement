<?php

namespace App\Services\Extraction;

use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use RuntimeException;
use Throwable;

/**
 * Parser requisition berbentuk spreadsheet (XLSX/XLS).
 *
 * Berbeda dengan PDF, spreadsheet punya koordinat sel pasti, jadi parsing
 * dilakukan per-kolom (bukan per-posisi karakter):
 *  1. Header dokumen dibaca dari pasangan label→nilai (mis. "VESSEL NAME" | "KIRANA DWITYA").
 *  2. Baris header tabel dideteksi dari kumpulan label kolom yang dikenal,
 *     lalu setiap label dipetakan ke indeks kolomnya.
 *  3. Baris item dibaca berdasarkan peta kolom tersebut: nomor, kode, deskripsi,
 *     unit, ROB, qty, remark. Qty yang menempel unit ("200 PCS") dipecah.
 *
 * Jika tidak ada sheet yang menghasilkan item (layout tidak dikenal), parser
 * jatuh ke mode teks: sheet diubah menjadi teks berkolom tetap lalu diproses
 * RequestPdfParser, sehingga bentuk baru tetap punya jalur ekstraksi.
 */
class ExcelRequestParser
{
    private const HEADER_LABELS = [
        'REQUISITION NO' => 'request_number',
        'REQUISITION NO.' => 'request_number',
        'REQUEST NO' => 'request_number',
        'REQUEST NO.' => 'request_number',
        'REQUEST NUMBER' => 'request_number',
        'PR NO' => 'request_number',
        'PR NO.' => 'request_number',
        'NO PR' => 'request_number',
        'MR NUMBER' => 'request_number',
        'MR NO' => 'request_number',
        'NO. MR' => 'request_number',
        'NO. PERMINTAAN' => 'request_number',
        'NOMOR PERMINTAAN' => 'request_number',

        'REQUESTED DATE' => 'request_date',
        'REQUEST DATE' => 'request_date',
        'PR DATE' => 'request_date',
        'TANGGAL PERMINTAAN' => 'request_date',
        'TANGGAL' => 'request_date',
        'DATE' => 'request_date',

        'VESSEL NAME' => 'vessel',
        'VESSEL' => 'vessel',
        'NAMA KAPAL' => 'vessel',
        'KAPAL' => 'vessel',
        'SHIP NAME' => 'vessel',

        'CREATED BY' => 'ordered_by',
        'ORDERED BY' => 'ordered_by',
        'REQUESTED BY' => 'ordered_by',
        'REQUESTOR' => 'ordered_by',
        'PEMESAN' => 'ordered_by',
        'DIMINTA OLEH' => 'ordered_by',

        'COMPANY' => 'customer',
        'CUSTOMER' => 'customer',
        'OWNER' => 'customer',
        'PERUSAHAAN' => 'customer',
    ];

    /** Label dekoratif: disimpan sebagai catatan header, bukan field utama. */
    private const CONTEXT_LABELS = [
        'EQUIPMENT' => 'Equipment',
        'ITEM GROUP' => 'Group',
        'PRIORITY' => 'Priority',
        'DEPARTMENT' => 'Department',
        'DEPT' => 'Department',
        "MAKER'S NAME" => 'Maker',
        'MAKER' => 'Maker',
        'TYPE / MODEL' => 'Type/Model',
        'TYPE' => 'Type',
        'MODEL' => 'Model',
        'SERIAL NO.' => 'Serial',
        'SERIAL NO' => 'Serial',
        'ANY SUPPORTING DOCS' => 'Docs',
        'ANY SUPPORTING DOCUMENT' => 'Docs',
        'SUPPORTING DOCS' => 'Docs',
        'REVIEWED/ ACK BY' => 'Reviewed',
        'REVIEWED/ACK BY' => 'Reviewed',
        'REVIEW /ACK BY' => 'Reviewed',
        'REVIEW/ACK BY' => 'Reviewed',
        'APPROVED BY' => 'Approved',
        'CHECKED BY' => 'Checked',
        'PREPARED BY' => 'Prepared',
    ];

    /** Alias label kolom tabel → peran internal. */
    private const COLUMN_LABELS = [
        'NO' => 'no',
        'NO.' => 'no',
        '#' => 'no',
        'ITEM NO' => 'item_code',
        'ITEM NO.' => 'item_code',
        'ITEM CODE' => 'item_code',
        'KODE' => 'item_code',
        'KODE BARANG' => 'item_code',
        'PART NO' => 'item_code',
        'PART NO.' => 'item_code',
        'PART NUMBER' => 'item_code',
        'IMPA' => 'item_code',
        'ITEM DESCRIPTION' => 'name',
        'DESCRIPTION' => 'name',
        'ITEM NAME' => 'name',
        'NAMA BARANG' => 'name',
        'URAIAN' => 'name',
        'MATERIAL' => 'name',
        'UNIT' => 'unit',
        'SATUAN' => 'unit',
        'UOM' => 'unit',
        'QTY' => 'qty',
        'REQD' => 'qty',
        'REQ QTY' => 'qty',
        'REQUEST QTY' => 'qty',
        'QUANTITY' => 'qty',
        'JUMLAH' => 'qty',
        'ROB' => 'rob_qty',
        'ROB QTY' => 'rob_qty',
        'APP' => 'app_qty',
        'APP QTY' => 'app_qty',
        'APPROVED QTY' => 'app_qty',
        'REMARKS' => 'remark',
        'REMARK' => 'remark',
        'KETERANGAN' => 'remark',
        'NOTE' => 'remark',
        'NOTES' => 'remark',
        'MAKER' => 'maker',
        'BRAND' => 'maker',
        'MERK' => 'maker',
        'UNIT PRICE' => 'ignore',
        'HARGA' => 'ignore',
        'PRICE' => 'ignore',
        'TOTAL' => 'ignore',
    ];

    private const STOP_MARKERS = [
        'TOTAL', 'GRAND TOTAL', 'JUMLAH', 'SUBTOTAL', 'SUB TOTAL',
        'PREPARED BY', 'CHECKED BY', 'APPROVED BY', 'ACKNOWLEDGED BY',
        'SIGNATURE', 'NOTE :', 'CATATAN', 'HORMAT KAMI',
    ];

    public function __construct(
        private readonly ExcelTextExtractor $textExtractor,
        private readonly RequestPdfParser $fallbackParser,
    ) {}

    /**
     * @return array{
     *   header: array<string, mixed>,
     *   items: array<int, array<string, mixed>>,
     *   field_confidence: array<string, float>,
     *   doc_type: string|null
     * }
     */
    public function parse(string $filePath): array
    {
        if (! file_exists($filePath)) {
            throw new RuntimeException("File not found: {$filePath}");
        }

        $spreadsheet = IOFactory::load($filePath);

        $best = null;
        foreach ($spreadsheet->getAllSheets() as $sheet) {
            $result = $this->parseSheet($sheet);
            if ($best === null) {
                $best = $result;

                continue;
            }
            // Prefer sheet with valid requisition header + items
            $bestHasHeader = $this->hasValidHeader($best['header']);
            $currHasHeader = $this->hasValidHeader($result['header']);
            if ($currHasHeader && ! $bestHasHeader) {
                $best = $result;
            } elseif ($currHasHeader === $bestHasHeader && count($result['items']) > count($best['items'])) {
                $best = $result;
            }
        }

        if ($best !== null && count($best['items']) > 0) {
            return $best;
        }

        // Layout tidak dikenal → pakai jalur teks (kolom tetap + parser PDF).
        try {
            $text = $this->textExtractor->extract($filePath);
            if (trim($text) !== '') {
                $parsed = $this->fallbackParser->parse($text);
                if (! empty($parsed['items'])) {
                    return $parsed;
                }
            }
        } catch (Throwable) {
            // jatuh ke hasil kosong di bawah
        }

        return $best ?? [
            'header' => $this->emptyHeader(),
            'items' => [],
            'field_confidence' => [],
            'doc_type' => null,
        ];
    }

    /** @return array<string, mixed> */
    private function parseSheet(Worksheet $sheet): array
    {
        $grid = $this->readGrid($sheet);
        $header = $this->emptyHeader();
        $context = [];
        $maxRow = $grid['maxRow'];

        // ---- Header dokumen: label → nilai di sebelah kanan (label lain dilewati)
        // Kolom yang memuat label dideteksi lebih dulu: pada blok header, label
        // berulang di kolom yang sama (A, E, …), sehingga sel di kolom label
        // tidak boleh dibaca sebagai nilai milik label di kirinya.
        $labelCols = [];
        for ($row = 1; $row <= min($maxRow, 40); $row++) {
            foreach ($grid['rows'][$row] ?? [] as $col => $text) {
                $label = $this->normalizeLabel($text);
                if (isset(self::HEADER_LABELS[$label]) || isset(self::CONTEXT_LABELS[$label])) {
                    $labelCols[$col] = true;
                }
            }
        }

        for ($row = 1; $row <= min($maxRow, 40); $row++) {
            $cells = $grid['rows'][$row] ?? [];
            foreach ($cells as $col => $text) {
                $label = $this->normalizeLabel($text);

                if (isset(self::HEADER_LABELS[$label])) {
                    $value = $this->valueRightOf($cells, $col, $labelCols);
                    if ($value !== null) {
                        $field = self::HEADER_LABELS[$label];
                        if ($header[$field] === null || $header[$field] === '') {
                            $header[$field] = $field === 'request_date'
                                ? $this->normalizeDateValue($value)
                                : $value;
                        }
                    }

                    continue;
                }

                if (isset(self::CONTEXT_LABELS[$label])) {
                    $value = $this->valueRightOf($cells, $col, $labelCols);
                    if ($value !== null) {
                        $context[self::CONTEXT_LABELS[$label]] = $value;
                    }
                }
            }
        }

        if ($context !== []) {
            $notes = [];
            foreach ($context as $key => $value) {
                $notes[] = "{$key}: {$value}";
            }
            $header['notes'] = implode('; ', $notes);
        }

        // ---- Header tabel item
        [$headerRow, $columns] = $this->findTableHeader($grid, min($maxRow, 80));

        $items = [];
        $category = null;

        if ($headerRow > 0 && isset($columns['name'])) {
            $lineNo = 0;
            for ($row = $headerRow + 1; $row <= $maxRow; $row++) {
                $cells = $grid['rows'][$row] ?? [];
                if ($cells === []) {
                    continue;
                }

                $rowText = strtoupper(implode(' ', array_values($cells)));
                if ($this->isStopRow($rowText)) {
                    break;
                }

                $name = $this->cell($cells, $columns, 'name');
                $no = $this->cell($cells, $columns, 'no');
                $qtyCell = $this->cell($cells, $columns, 'qty');
                $unitCell = $this->cell($cells, $columns, 'unit');
                $rowRemark = $this->cell($cells, $columns, 'remark');

                // Remark yang berlanjut pada baris tanpa item baru tetap milik item sebelumnya.
                if (($name === null || $name === '') && $no === null && $qtyCell === null && $unitCell === null && $rowRemark !== null && $items !== []) {
                    $last = count($items) - 1;
                    $existingRemark = trim((string) ($items[$last]['remark'] ?? ''));
                    $items[$last]['remark'] = $existingRemark === '' ? $rowRemark : $existingRemark.'; '.$rowRemark;
                    $existingSpec = trim((string) ($items[$last]['spec'] ?? ''));
                    $items[$last]['spec'] = $existingSpec === '' ? $rowRemark : $existingSpec.'; '.$rowRemark;

                    continue;
                }

                // Baris kategori: "02. Filtration" / "A. SPARE PART" tanpa qty
                if ($name !== null && $no === null && $qtyCell === null) {
                    if ($this->looksLikeCategory($name)) {
                        $category = $this->cleanName(preg_replace('/^[A-Z0-9]{1,3}[\.\)]\s*/i', '', $name));

                        continue;
                    }

                    // Deskripsi yang terpotong ke baris berikutnya milik item sebelumnya.
                    if ($items !== []) {
                        $suffix = $this->cleanName($name);
                        if ($suffix !== '') {
                            $last = count($items) - 1;
                            $items[$last]['name_raw'] = $this->cleanName($items[$last]['name_raw'].' '.$suffix);

                            $contCode = $this->cell($cells, $columns, 'item_code');
                            if (($items[$last]['item_code'] ?? null) === null && $contCode !== null && $contCode !== '') {
                                $items[$last]['item_code'] = $contCode;
                                $items[$last]['spec'] = trim('Item No: '.$contCode.($items[$last]['spec'] ? '; '.$items[$last]['spec'] : ''));
                            }
                        }

                        continue;
                    }
                }

                if ($name === null || $name === '') {
                    continue;
                }

                // Nomor baris harus urut bila kolom nomor tersedia.
                if ($no !== null && $no !== '' && ! preg_match('/^\d{1,3}$/', $no)) {
                    continue;
                }

                if ($no !== null && $no !== '' && (int) $no !== $lineNo + 1) {
                    // nomor tidak berurutan → tetap terima bila qty/unit ada
                    if ($qtyCell === null && $unitCell === null) {
                        continue;
                    }
                }

                $lineNo++;

                $rawQty = $qtyCell;
                $rawUnit = $unitCell;
                [$quantity, $unitFromQty] = $this->parseQty($rawQty);
                $unit = $this->cleanUnit($rawUnit) ?? $unitFromQty;

                $itemCode = $this->cell($cells, $columns, 'item_code');
                $rob = $this->parseQty($this->cell($cells, $columns, 'rob_qty'))[0];
                $app = $this->parseQty($this->cell($cells, $columns, 'app_qty'))[0];
                $remark = $this->cell($cells, $columns, 'remark');
                $maker = $this->cell($cells, $columns, 'maker');

                $specParts = [];
                if ($itemCode !== null && $itemCode !== '') {
                    $specParts[] = 'Item No: '.$itemCode;
                }
                if ($maker !== null && $maker !== '' && ! $this->isNoise($maker)) {
                    $specParts[] = 'Maker: '.$maker;
                }
                if ($rob !== null) {
                    $specParts[] = 'ROB: '.$this->trimNumber($rob);
                }
                if ($app !== null) {
                    $specParts[] = 'App: '.$this->trimNumber($app);
                }
                if ($remark !== null && $remark !== '' && ! $this->isNoise($remark)) {
                    $specParts[] = $remark;
                }

                $confidence = $this->scoreConfidence($quantity, $unit, $itemCode);

                $items[] = [
                    'line_no' => $lineNo,
                    'name_raw' => $this->cleanName($name),
                    'quantity' => $quantity,
                    'unit' => $unit,
                    'spec' => $specParts ? implode('; ', $specParts) : null,
                    'confidence' => $confidence,
                    'item_code' => $itemCode,
                    'maker' => $maker,
                    'part_number' => null,
                    'rob_qty' => $rob,
                    'app_qty' => $app,
                    'category' => $category,
                    'remark' => $remark,
                ];
            }
        }

        return [
            'header' => $header,
            'items' => $items,
            'field_confidence' => $this->confidenceFor($header),
            'doc_type' => $items !== [] ? 'spreadsheet_requisition' : null,
        ];
    }

    // ------------------------------------------------------------------ grid

    /**
     * @return array{rows: array<int, array<int, string>>, maxRow: int, maxCol: int}
     */
    private function readGrid(Worksheet $sheet): array
    {
        $maxRow = $sheet->getHighestDataRow();
        $maxCol = Coordinate::columnIndexFromString($sheet->getHighestDataColumn());

        $rows = [];
        for ($row = 1; $row <= $maxRow; $row++) {
            $cells = [];
            for ($col = 1; $col <= $maxCol; $col++) {
                $text = $this->cellText($sheet, $col, $row);
                if ($text !== '') {
                    $cells[$col] = $text;
                }
            }
            if ($cells !== []) {
                $rows[$row] = $cells;
            }
        }

        return ['rows' => $rows, 'maxRow' => $maxRow, 'maxCol' => $maxCol];
    }

    private function cellText(Worksheet $sheet, int $col, int $row): string
    {
        $coordinate = Coordinate::stringFromColumnIndex($col).$row;
        $cell = $sheet->getCell($coordinate);
        $value = $cell->getCalculatedValue();

        if ($value === null) {
            return '';
        }

        if (is_bool($value)) {
            return $value ? 'YES' : 'NO';
        }

        if (is_numeric($value) && ExcelDate::isDateTime($cell)) {
            try {
                return ExcelDate::excelToDateTimeObject((float) $value)->format('d/m/Y');
            } catch (Throwable) {
                // biarkan sebagai angka
            }
        }

        if (is_float($value) && floor($value) === $value) {
            return (string) (int) $value;
        }

        return $this->cleanText((string) $value);
    }

    private function normalizeDateValue(string $value): ?string
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }

        // Serial Excel yang sampai sebagai string (sel tanpa format tanggal).
        if (preg_match('/^\d{5}$/', $value)) {
            try {
                return ExcelDate::excelToDateTimeObject((float) $value)->format('Y-m-d');
            } catch (Throwable) {
                // lanjut ke parser tanggal biasa
            }
        }

        // Format eksplisit — jangan pakai strtotime untuk d/m/Y karena
        // PHP membacanya sebagai m/d/Y (6/11/2026 → 11 Juni, bukan 6 Nov).
        $formats = [
            'd/m/Y', 'd-m-Y', 'd.m.Y', 'Y-m-d', 'Y/m/d',
            'd/m/y', 'd-m-y', 'j M Y', 'j F Y', 'M j, Y', 'F j, Y',
            'd M Y', 'd F Y',
        ];

        foreach ($formats as $format) {
            $dt = \DateTime::createFromFormat('!'.$format, $value);
            if ($dt instanceof \DateTime && $dt->format($format) === $value) {
                return $dt->format('Y-m-d');
            }
        }

        $ts = strtotime($value);

        return $ts === false ? null : date('Y-m-d', $ts);
    }

    /**
     * Cari baris header tabel: baris dengan label kolom terbanyak (min 2, harus ada kolom nama).
     *
     * @return array{0: int, 1: array<string, int>}
     */
    private function findTableHeader(array $grid, int $limit): array
    {
        $bestRow = 0;
        $bestCols = [];
        $bestScore = 0;

        for ($row = 1; $row <= $limit; $row++) {
            $cells = $grid['rows'][$row] ?? [];
            if ($cells === []) {
                continue;
            }

            $cols = [];
            foreach ($cells as $col => $text) {
                $label = $this->normalizeLabel($text);
                if (isset(self::COLUMN_LABELS[$label])) {
                    $role = self::COLUMN_LABELS[$label];
                    if ($role === 'ignore') {
                        continue;
                    }
                    // label pertama menang (hindari "NO" menimpa "ITEM NO")
                    if (! isset($cols[$role])) {
                        $cols[$role] = $col;
                    }
                }
            }

            if (! isset($cols['name'])) {
                continue;
            }

            $score = count($cols);
            if ($score > $bestScore) {
                $bestScore = $score;
                $bestRow = $row;
                $bestCols = $cols;
            }
        }

        return [$bestRow, $bestCols];
    }

    /** @param array<int, string> $cells */
    private function valueRightOf(array $cells, int $labelCol, array $labelCols): ?string
    {
        $limit = $labelCol + 8;
        for ($col = $labelCol + 1; $col <= $limit; $col++) {
            if (! isset($cells[$col])) {
                continue;
            }
            // Kolom ini memuat label (di baris lain) → bukan nilai
            if (isset($labelCols[$col])) {
                return null;
            }
            $text = trim($cells[$col]);
            if ($text === '') {
                continue;
            }
            $label = $this->normalizeLabel($text);
            if (isset(self::HEADER_LABELS[$label]) || isset(self::CONTEXT_LABELS[$label])) {
                return null; // sel di kanan adalah label lain, bukan nilai
            }

            return $text;
        }

        return null;
    }

    private function isStopRow(string $rowText): bool
    {
        foreach (self::STOP_MARKERS as $marker) {
            if (str_contains($rowText, $marker)) {
                return true;
            }
        }

        return false;
    }

    /** @param array<int, string> $cells */
    private function cell(array $cells, array $columns, string $role): ?string
    {
        $col = $columns[$role] ?? null;
        if ($col === null) {
            return null;
        }

        $value = $cells[$col] ?? null;
        if ($value === null) {
            return null;
        }

        $value = trim($value);

        return $value === '' ? null : $value;
    }

    // ---------------------------------------------------------------- values

    /** @return array{0: ?float, 1: ?string} */
    private function parseQty(?string $raw): array
    {
        if ($raw === null) {
            return [null, null];
        }

        $text = trim($raw);
        if ($text === '' || $this->isNoise($text)) {
            return [null, null];
        }

        // "200 PCS", "200PCS", "2.000 PCS", "1,5 M"
        if (preg_match('/^([\d.,]+)\s*([A-Za-z]+)?$/', $text, $m)) {
            $number = $m[1];
            $unit = $m[2] ?? null;

            if (str_contains($number, ',') && str_contains($number, '.')) {
                $number = str_replace('.', '', $number);
                $number = str_replace(',', '.', $number);
            } elseif (preg_match('/^\d{1,3}(\.\d{3})+$/', $number)) {
                $number = str_replace('.', '', $number);
            } elseif (substr_count($number, ',') === 1 && preg_match('/,\d{1,2}$/', $number)) {
                $number = str_replace(',', '.', $number);
            } else {
                $number = str_replace(',', '', $number);
            }

            return [$this->parseNumber($number), $unit ? $this->cleanUnit($unit) : null];
        }

        return [null, null];
    }

    private function parseNumber(string $value): ?float
    {
        if (! is_numeric($value)) {
            return null;
        }

        return (float) $value;
    }

    private function trimNumber(float $value): string
    {
        return rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.');
    }

    private function cleanUnit(?string $unit): ?string
    {
        if ($unit === null) {
            return null;
        }

        $unit = strtoupper(trim($unit));
        if ($unit === '' || in_array($unit, ['NIL', '-', '0'], true)) {
            return null;
        }

        $map = [
            'PCS' => 'PCS', 'PC' => 'PC', 'PCE' => 'PCS', 'PIECE' => 'PCS',
            'UNIT' => 'UNIT', 'SET' => 'SET', 'ROLL' => 'ROLL', 'M' => 'M',
            'MTR' => 'MTR', 'KG' => 'KG', 'L' => 'L', 'LTR' => 'LTR',
            'BOX' => 'BOX', 'DRUM' => 'DRUM', 'PAIL' => 'PAIL', 'CAN' => 'CAN',
            'BTG' => 'BTG', 'LBR' => 'LBR', 'SHEET' => 'SHEET', 'BAG' => 'BAG',
        ];

        return $map[$unit] ?? $unit;
    }

    private function isNoise(?string $value): bool
    {
        if ($value === null) {
            return true;
        }

        $v = strtoupper(trim($value));

        return in_array($v, ['', '-', 'NIL', 'N/A', 'NA', 'NO', 'NONE', '0'], true);
    }

    private function cleanText(string $value): string
    {
        return trim(preg_replace('/\s+/u', ' ', $value));
    }

    /** Hapus koma/semicolon/titik berlebih di ujung nama item. */
    private function cleanName(string $value): string
    {
        $value = trim(preg_replace('/\s+/u', ' ', $value));
        $value = preg_replace('/[,\;\.\-]+\s*$/', '', $value);

        return trim($value);
    }

    /** Deteksi baris kategori (\"02. Filtration\", \"A. SPARE PART\", \"III. ENGINE\"). */
    private function looksLikeCategory(string $value): bool
    {
        $v = trim($value);

        // Pola awalan \"1.\" \"02.\" \"A.\" \"III.\" diikuti spasi dan teks
        if (preg_match('/^[0-9]{1,2}[\.\)]\s+\S+/', $v)) {
            return true;
        }
        if (preg_match('/^[A-Z]{1,3}[\.\)]\s+\S+/', $v)) {
            return true;
        }
        // Angka romawi singkat + titik
        if (preg_match('/^(I{1,3}|IV|V|VI{0,3}|IX|X)[\.\)]\s+\S+/i', $v)) {
            return true;
        }

        // Nama sangat pendek (<= 30) dan huruf besar seluruhnya tanpa digit
        // → berpotensi heading, tapi hindari \"BOLTS AND NUTS\" yang panjang.
        if (mb_strlen($v) <= 30
            && $v === strtoupper($v)
            && ! preg_match('/\d/', $v)
            && preg_match('/\b(SPARE PART|EQUIPMENT|CATEGORY|SECTION|GROUP)\b/', $v)) {
            return true;
        }

        return false;
    }

    private function normalizeLabel(string $value): string
    {
        $value = strtoupper($this->cleanText($value));

        return trim($value, ' :');
    }

    private function scoreConfidence(?float $qty, ?string $unit, ?string $itemCode): float
    {
        $score = 0.5;
        if ($qty !== null) {
            $score += 0.25;
        }
        if ($unit !== null) {
            $score += 0.15;
        }
        if ($itemCode !== null && $itemCode !== '') {
            $score += 0.05;
        }

        return min(0.98, $score);
    }

    /** @return array<string, mixed> */
    private function emptyHeader(): array
    {
        return [
            'request_number' => null,
            'request_date' => null,
            'customer' => null,
            'vessel' => null,
            'ordered_by' => null,
            'notes' => null,
            'company' => null,
        ];
    }

    private function hasValidHeader(array $header): bool
    {
        $required = ['request_number', 'vessel', 'ordered_by'];
        $count = 0;
        foreach ($required as $field) {
            if (! empty($header[$field])) {
                $count++;
            }
        }

        return $count >= 2;
    }

    /** @return array<string, float> */
    private function confidenceFor(array $header): array
    {
        $confidence = [];
        foreach ($header as $key => $value) {
            $confidence[$key] = ($value !== null && $value !== '') ? 0.9 : 0.0;
        }

        return $confidence;
    }
}
