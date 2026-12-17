<?php

namespace App\Http\Controllers\Procurement;

use App\Http\Controllers\Controller;
use App\Models\Attachment;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Item;
use App\Models\Request as RequestModel;
use App\Models\RequestItem;
use App\Models\Unit;
use App\Models\User;
use App\Models\Vessel;
use App\Services\AuditLogger;
use App\Services\Extraction\ExtractionService;
use App\Services\Extraction\PreviewReadFilter;
use App\Services\Items\ItemMasterService;
use App\Services\RequestStatusService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;

class RequestExtractionController extends Controller
{
    public function __construct(
        private ExtractionService $extractionService,
        private AuditLogger $auditLogger,
        private RequestStatusService $statusService,
        private ItemMasterService $itemMaster,
    ) {}

    /** Upload PDF/XLSX PR untuk diekstrak */
    public function upload(Request $httpRequest)
    {
        $this->authorize('create', RequestModel::class);

        $v = $httpRequest->validate([
            'file' => 'required|file|mimes:pdf,xlsx,xls|max:10240',
            'customer_id' => 'nullable|exists:customers,id',
            'vessel_id' => 'nullable|exists:vessels,id',
        ]);

        $result = $this->extractionService->processUploadedPdf(
            $v['file'],
            $httpRequest->user(),
            $v['customer_id'] ?? null,
            $v['vessel_id'] ?? null
        );

        return redirect()->route('requests.review', $result['request'])
            ->with('success', 'Dokumen diunggah dan diekstrak. Silakan review hasilnya.');
    }

    /** Status ekstraksi (polling) */
    public function status(RequestModel $request)
    {
        $this->authorize('view', $request);

        $latestRun = $request->extractionRuns()->latest('id')->first();

        return response()->json([
            'extraction_status' => $request->extraction_status,
            'latest_run' => $latestRun ? [
                'id' => $latestRun->id,
                'status' => $latestRun->status,
                'error' => $latestRun->error,
                'duration' => $latestRun->duration_ms,
            ] : null,
        ]);
    }

    /** Halaman review hasil ekstraksi (Inertia page) */
    public function review(RequestModel $request)
    {
        $this->authorize('view', $request);

        $latestRun = $request->extractionRuns()->latest('id')
            ->select('id', 'request_id', 'attachment_id', 'method', 'parser_version', 'status', 'field_confidence', 'raw_output', 'duration_ms', 'error')
            ->first();

        $extractedDuplicateOwner = is_array($latestRun?->raw_output)
            ? ($latestRun->raw_output['duplicate_owner'] ?? null)
            : null;

        $request->load([
            'customer', 'vessel', 'pic',
            'items' => fn ($q) => $q->orderBy('line_no')->with(['item.unit', 'unit']),
        ]);

        return Inertia::render('Procurement/Requests/Review', [
            'request' => $request->loadMissing('items.item', 'items.unit'),
            'can' => [
                'update' => request()->user()?->can('update', $request),
            ],
            'latestRun' => $latestRun,
            'sourcePdf' => $request->sourceAttachment ? [
                'name' => $request->sourceAttachment->original_name,
                'size' => $request->sourceAttachment->size,
                'url' => route('requests.source-pdf', $request),
                'kind' => $this->sourceKind($request->sourceAttachment),
                'preview_url' => $this->sourceKind($request->sourceAttachment) === 'excel'
                    ? route('requests.source-preview', $request)
                    : route('requests.source-pdf', $request),
            ] : null,
            'companies' => Company::where('is_active', true)
                ->orderBy('name')->get(['id', 'code', 'name']),
            'units' => Unit::orderBy('name')->get(['id', 'name']),
            'customers' => Customer::orderBy('name')->get(['id', 'name']),
            'vessels' => Vessel::orderBy('name')->get(['id', 'name', 'code', 'customer_id']),
            'canDelegate' => request()->user()?->hasAnyRole(['super-admin', 'manajemen-purchasing', 'admin-procurement']) ?? false,
            'picOptions' => (request()->user()?->hasAnyRole(['super-admin', 'manajemen-purchasing', 'admin-procurement']) ?? false) ? User::orderBy('name')->get(['id', 'name']) : [],
            'requestNumberOwners' => (request()->user()?->hasAnyRole(['super-admin', 'manajemen-purchasing', 'admin-procurement']) ?? false) ? RequestModel::whereNotNull('request_number')->with('pic:id,name')->get(['id', 'customer_id', 'request_number', 'pic_id']) : [],
            'extractedDuplicateOwner' => (request()->user()?->hasAnyRole(['super-admin', 'manajemen-purchasing', 'admin-procurement']) ?? false) ? $extractedDuplicateOwner : null,
            'currentPicId' => $request->pic_id,
            'requestCustomerId' => $request->customer_id,
            'requestNumber' => $request->request_number,
            'items' => Item::orderBy('name')->get(['id', 'code', 'name', 'normalized_name', 'unit_id', 'description']),
        ]);
    }

    /** Tampilkan dokumen sumber (PDF/XLSX) secara inline untuk preview di halaman review */
    public function sourcePdf(RequestModel $request)
    {
        $this->authorize('view', $request);

        $attachment = $request->sourceAttachment;
        abort_unless($attachment, 404, 'Dokumen sumber tidak ditemukan untuk request ini.');

        $path = $attachment->absolutePath();
        abort_unless($path && is_file($path), 404, 'File sumber tidak ditemukan di storage.');

        $extension = strtolower($attachment->file_type ?: pathinfo($attachment->file_path, PATHINFO_EXTENSION));

        $mimeMap = [
            'pdf' => 'application/pdf',
            'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'xls' => 'application/vnd.ms-excel',
        ];

        $mime = $mimeMap[$extension] ?? ($attachment->mime ?: 'application/octet-stream');
        $disposition = $extension === 'pdf' ? 'inline' : 'attachment';

        // Nama berkas mentah bisa mengandung kutip / CRLF: bersihkan sebelum masuk header.
        $safeName = preg_replace('/[^\pL\pN\-_. ]+/u', '_', (string) $attachment->original_name) ?: 'dokumen';
        $safeName = substr($safeName, 0, 150);

        return response()->file($path, [
            'Content-Type' => $mime,
            'Content-Disposition' => $disposition.'; filename="'.$safeName.'"',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "sandbox; default-src 'none'; style-src 'unsafe-inline'; img-src data:",
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /** Render Excel sebagai HTML untuk preview (inline) */
    public function sourcePreview(RequestModel $request)
    {
        $this->authorize('view', $request);

        $attachment = $request->sourceAttachment;
        abort_unless($attachment, 404, 'Dokumen sumber tidak ditemukan untuk request ini.');

        $path = $attachment->absolutePath();
        abort_unless($path && is_file($path), 404, 'File sumber tidak ditemukan di storage.');

        $extension = strtolower($attachment->file_type ?: pathinfo($attachment->file_path, PATHINFO_EXTENSION));
        abort_unless(in_array($extension, ['xlsx', 'xls']), 400, 'Hanya file Excel yang didukung untuk preview HTML.');

        $headers = [
            'Content-Type' => 'text/html; charset=utf-8',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'; img-src 'none'; script-src 'none'; frame-ancestors 'self'",
            'Cache-Control' => 'private, no-store',
        ];

        try {
            $reader = IOFactory::createReader($extension === 'xlsx' ? 'Xlsx' : 'Xls');
            // Batasi sel yang dibaca (bukan seluruh 1 juta baris), tetapi tetap baca gaya
            // supaya warna/tebal/merge tampil. Nilai gaya disanitasi sebelum masuk HTML.
            $reader->setReadFilter(new PreviewReadFilter(
                self::PREVIEW_MAX_ROWS,
                self::PREVIEW_MAX_COLS
            ));
            $spreadsheet = $reader->load($path);
        } catch (\Throwable $e) {
            report($e);

            return response($this->previewFallbackHtml(), 200, $headers);
        }

        try {
            $html = $this->buildExcelHtmlPreview($spreadsheet, (string) $attachment->original_name);
        } catch (\Throwable $e) {
            report($e);

            return response($this->previewFallbackHtml(), 200, $headers);
        }

        return response($html, 200, $headers);
    }

    private function previewFallbackHtml(): string
    {
        return '<!DOCTYPE html><html lang="id"><body style="font-family:Arial,Helvetica,sans-serif;padding:24px;color:#7A2412;">'
            .'<h3 style="margin:0 0 8px;">Preview Excel tidak tersedia</h3>'
            .'<p style="margin:0 0 12px;font-size:13px;">Silakan unduh file untuk melihat isinya.</p></body></html>';
    }

    private const PREVIEW_MAX_ROWS = 500;

    private const PREVIEW_MAX_COLS = 30;

    private function buildExcelHtmlPreview(Spreadsheet $spreadsheet, string $filename): string
    {
        $sheetsHtml = '';
        $sheetCount = $spreadsheet->getSheetCount();

        for ($sheetIdx = 0; $sheetIdx < $sheetCount; $sheetIdx++) {
            $spreadsheet->setActiveSheetIndex($sheetIdx);
            $sheet = $spreadsheet->getActiveSheet();
            $sheetTitle = (string) $sheet->getTitle();

            // Batas keras: file dengan sel terformat sampai 1 juta baris tidak boleh meledakkan memori.
            $highestRow = min((int) $sheet->getHighestDataRow(), self::PREVIEW_MAX_ROWS);
            $highestColIdx = min(
                Coordinate::columnIndexFromString($sheet->getHighestDataColumn()),
                self::PREVIEW_MAX_COLS
            );
            $truncated = (int) $sheet->getHighestDataRow() > $highestRow
                || Coordinate::columnIndexFromString($sheet->getHighestDataColumn()) > $highestColIdx;

            // Peta merge dihitung sekali (bukan per sel) agar kompleksitasnya tidak kubik.
            $spans = [];   // "row:col" => [rowspan, colspan]
            $covered = []; // "row:col" => true
            foreach ($sheet->getMergeCells() as $range) {
                [$start, $end] = array_pad(explode(':', $range, 2), 2, $range);
                $startCol = Coordinate::columnIndexFromString(preg_replace('/\d+/', '', $start));
                $startRow = (int) preg_replace('/\D/', '', $start);
                $endCol = Coordinate::columnIndexFromString(preg_replace('/\d+/', '', $end));
                $endRow = (int) preg_replace('/\D/', '', $end);

                if ($startRow > $highestRow || $startCol > $highestColIdx) {
                    continue;
                }

                $endRow = min($endRow, $highestRow);
                $endCol = min($endCol, $highestColIdx);
                $spans[$startRow.':'.$startCol] = [$endRow - $startRow + 1, $endCol - $startCol + 1];

                for ($r = $startRow; $r <= $endRow; $r++) {
                    for ($c = $startCol; $c <= $endCol; $c++) {
                        if ($r !== $startRow || $c !== $startCol) {
                            $covered[$r.':'.$c] = true;
                        }
                    }
                }
            }

            $table = '<table class="excel-preview-table" style="border-collapse:collapse;font-size:11px;font-family:Arial,Helvetica,sans-serif;">';
            for ($row = 1; $row <= $highestRow; $row++) {
                $table .= '<tr style="height:20px;">';
                for ($col = 1; $col <= $highestColIdx; $col++) {
                    $key = $row.':'.$col;
                    if (isset($covered[$key])) {
                        continue;
                    }

                    [$rowspan, $colspan] = $spans[$key] ?? [1, 1];
                    $cell = $sheet->getCell(
                        Coordinate::stringFromColumnIndex($col).$row
                    );
                    $value = $cell->getFormattedValue();

                    // Ekstrak gaya sel & sanitasi: hanya properti aman yang diizinkan.
                    $css = 'border:1px solid #ddd;padding:3px 5px;vertical-align:top;';

                    $fill = $cell->getStyle()->getFill();
                    if ($fill->getFillType() !== Fill::FILL_NONE) {
                        $bg = $this->safeCssColor($fill->getStartColor()->getARGB());
                        if ($bg) {
                            $css .= 'background:'.$bg.';';
                        }
                    }

                    $font = $cell->getStyle()->getFont();
                    if ($font->getBold()) {
                        $css .= 'font-weight:700;';
                    }
                    if ($font->getItalic()) {
                        $css .= 'font-style:italic;';
                    }
                    $fc = $this->safeCssColor($font->getColor()->getARGB());
                    if ($fc) {
                        $css .= 'color:'.$fc.';';
                    }

                    $align = strtolower((string) $cell->getStyle()->getAlignment()->getHorizontal());
                    if (in_array($align, ['left', 'center', 'right', 'justify'], true)) {
                        $css .= 'text-align:'.$align.';';
                    }
                    if ($cell->getStyle()->getAlignment()->getWrapText()) {
                        $css .= 'white-space:normal;';
                    }

                    $table .= sprintf(
                        '<td rowspan="%d" colspan="%d" style="%s">%s</td>',
                        $rowspan,
                        $colspan,
                        $css,
                        htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
                    );
                }
                $table .= '</tr>';
            }
            $table .= '</table>';

            if ($truncated) {
                $table .= '<p style="margin:8px 0 0;font-size:11px;color:#7A2412;">Pratinjau dibatasi '
                    .self::PREVIEW_MAX_ROWS.' baris \u00d7 '.self::PREVIEW_MAX_COLS
                    .' kolom. Unduh file untuk melihat isi lengkap.</p>';
            }

            $sheetsHtml .= sprintf(
                '<div class="sheet-preview" style="margin-bottom:32px;">'
                .'<h4 style="margin:0 0 8px;padding:4px 8px;background:#0F5C4D;color:#fff;font-size:12px;font-weight:600;border-radius:4px;">%s</h4>'
                .'<div style="overflow:auto;border:1px solid #e0e0e0;border-radius:4px;">%s</div>'
                .'</div>',
                htmlspecialchars($sheetTitle, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
                $table
            );
        }

        $safeFilename = htmlspecialchars($filename, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        return '<!DOCTYPE html><html lang="id"><head><meta charset="UTF-8">'
            .'<meta name="viewport" content="width=device-width, initial-scale=1.0">'
            .'<title>Preview Excel: '.$safeFilename.'</title>'
            .'<style>body{margin:0;padding:16px;background:#f5f5f5;font-family:Arial,Helvetica,sans-serif;}'
            .'.header{margin-bottom:16px;}.header h2{margin:0;font-size:16px;color:#1f1e1d;}'
            .'.header .meta{color:#6b6a68;font-size:12px;}'
            .'.sheet-preview{background:#fff;padding:12px;border-radius:6px;box-shadow:0 1px 3px rgba(0,0,0,0.08);}'
            .'.excel-preview-table{width:max-content;min-width:100%;}'
            .'.excel-preview-table td{white-space:nowrap;overflow:hidden;text-overflow:ellipsis;}</style></head><body>'
            .'<div class="header"><h2>'.$safeFilename.'</h2>'
            .'<div class="meta">Preview spreadsheet \u2022 '.$sheetCount.' sheet(s)</div></div>'
            .$sheetsHtml.'</body></html>';
    }

    /**
     * Sanitasi warna ARGB dari PhpSpreadsheet → CSS hex #RRGGBB.
     * Hanya terima 6 atau 8 hex digit. Buang alpha (8-char → 6-char).
     * Nilai tidak valid → null (tidak di-render).
     */
    private function safeCssColor(?string $argb): ?string
    {
        if (! $argb) {
            return null;
        }
        if (! preg_match('/^[0-9A-Fa-f]{6,8}$/', $argb)) {
            return null;
        }
        $hex = strtoupper($argb);
        if (strlen($hex) === 8) {
            $hex = substr($hex, 2); // buang alpha FF/00
        }

        return '#'.$hex;
    }

    /** Tentukan jenis sumber: 'pdf' | 'excel' */
    private function sourceKind(Attachment $attachment): string
    {
        $ext = strtolower($attachment->file_type ?: pathinfo($attachment->file_path, PATHINFO_EXTENSION));

        return in_array($ext, ['xlsx', 'xls']) ? 'excel' : 'pdf';
    }

    /** Konfirmasi review → simpan item, ubah status ke in_pricing lewat service transisi */
    public function confirm(Request $httpRequest, RequestModel $request)
    {
        // Izinkan admin-procurement mendelegasikan PIC saat konfirmasi ekstraksi
        // (changeOwner policy sudah allow admin-procurement), selain itu perlu update.
        if (! $httpRequest->user()->can('update', $request) && ! $httpRequest->user()->can('changeOwner', $request)) {
            abort(403);
        }

        // Versi client wajib untuk pengecekan optimistic lock
        $v = $httpRequest->validate([
            'header' => ['required', 'array'],
            'header.customer_id' => ['required', 'exists:customers,id'],
            'header.company_id' => ['nullable', 'exists:companies,id'],
            'header.vessel_id' => ['nullable', 'exists:vessels,id'],
            'header.pic_id' => ['nullable', 'exists:users,id'],
            'header.request_date' => ['required', 'date'],
            'header.ordered_by' => ['nullable', 'string', 'max:255'],
            'header.notes' => ['nullable', 'string'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.id' => ['nullable', 'integer'],
            'items.*.line_no' => ['required', 'integer'],
            'items.*.name_raw' => ['required', 'string', 'max:500'],
            'items.*.item_id' => ['nullable', 'exists:items,id'],
            'items.*.quantity' => ['required', 'numeric', 'min:0.01'],
            'items.*.unit_id' => ['nullable', 'exists:units,id'],
            'items.*.spec' => ['nullable', 'string'],
            'items.*.needs_review' => ['boolean'],
            'number_confirmation' => ['sometimes', 'boolean'],
            'manual_request_number' => ['nullable', 'string', 'max:100'],
            'number_action' => ['sometimes', 'in:open_existing,keep_new'], // default: block
            'version' => ['required', 'integer'],
        ]);

        // Item yang dikirim harus milik request ini
        $ownedIds = $request->items()->pluck('id')->map(fn ($id) => (int) $id)->all();
        foreach ($v['items'] as $index => $itemData) {
            if (isset($itemData['id']) && ! in_array((int) $itemData['id'], $ownedIds, true)) {
                throw ValidationException::withMessages([
                    "items.{$index}.id" => 'Item tidak termasuk request ini.',
                ]);
            }
        }

        // Status hanya boleh maju lewat matriks transisi
        if ($request->extraction_status === 'in_pricing') {
            throw ValidationException::withMessages([
                'status' => 'Request sudah dikonfirmasi dan berada pada tahap Input Harga.',
            ]);
        }
        if (! RequestStatusService::canPerform($request, $httpRequest->user(), 'price')) {
            abort(403, 'Anda tidak berwenang mengonfirmasi request ini.');
        }

        // Konfirmasi nomor wajib bila resolver meminta
        if ($request->number_needs_confirmation && ! ($v['number_confirmation'] ?? false)) {
            throw ValidationException::withMessages([
                'number_confirmation' => 'Nomor request ini perlu dikonfirmasi secara eksplisit.',
            ]);
        }

        // Cek duplikat nomor per customer (termasuk soft-deleted)
        $conflictNote = $request->number_conflict_note;
        $resolvedNumber = trim((string) ($v['manual_request_number'] ?? '')) !== ''
            ? trim($v['manual_request_number'])
            : $request->request_number;
        $duplicate = RequestModel::withTrashed()
            ->where('customer_id', $v['header']['customer_id'])
            ->where('request_number', $resolvedNumber)
            ->where('id', '<>', $request->id)
            ->exists();

        if ($duplicate) {
            $existing = RequestModel::withTrashed()
                ->where('customer_id', $v['header']['customer_id'])
                ->where('request_number', $resolvedNumber)
                ->where('id', '<>', $request->id)
                ->first(['id', 'request_number', 'customer_id']);

            // Default: block dengan pesan jelas + id request existing
            if (empty($v['number_action'])) {
                throw ValidationException::withMessages([
                    'manual_request_number' => "Nomor {$resolvedNumber} sudah dipakai customer ini (request #{$existing->id}). "
                        .'Gunakan number_action=keep_new untuk menambahkan suffix, '
                        .'atau number_action=open_existing untuk membuka request yang sudah ada.',
                    'duplicate_request_id' => $existing->id,
                ]);
            }

            if ($v['number_action'] === 'open_existing') {
                return redirect()->route('requests.review', $existing)
                    ->with('info', "Request existing ditemukan: {$existing->request_number} (#{$existing->id}).");
            }

            // keep_new → buat suffix -1, -2, …
            $baseNumber = preg_match('/^(.*)-\\d{1,3}$/', (string) $resolvedNumber, $m) ? $m[1] : $resolvedNumber;
            $suffix = 1;
            do {
                $candidate = $baseNumber.'-'.$suffix;
                $suffix++;
            } while (RequestModel::withTrashed()
                ->where('customer_id', $v['header']['customer_id'])
                ->where('request_number', $candidate)
                ->where('id', '<>', $request->id)
                ->exists());

            $conflictNote = trim(($conflictNote ? $conflictNote.' ' : '')
                ."Nomor {$resolvedNumber} sudah dipakai customer ini; disimpan sebagai {$candidate}.");
            $resolvedNumber = $candidate;
        }

        // Delegasi PIC hanya untuk peran yang berwenang (sama dengan guard di halaman review).
        $canDelegate = $httpRequest->user()?->hasAnyRole(['super-admin', 'manajemen-purchasing']) ?? false;
        $newPicId = $canDelegate
            ? (int) ($v['header']['pic_id'] ?? $request->pic_id)
            : (int) $request->pic_id;

        DB::transaction(function () use ($request, $v, $resolvedNumber, $conflictNote, $httpRequest, $newPicId) {
            // Kunci baris request + cek versi di dalam transaksi (atomik)
            $locked = RequestModel::whereKey($request->id)->lockForUpdate()->firstOrFail();
            if ((int) $locked->version !== (int) $v['version']) {
                throw ValidationException::withMessages([
                    'version' => 'Data sudah diperbarui pengguna lain. Muat ulang halaman.',
                ]);
            }

            // Header update
            $oldHeader = $request->only([
                'request_number', 'customer_id', 'vessel_id',
                'request_date', 'ordered_by', 'notes',
                'extraction_status', 'number_needs_confirmation',
                'number_conflict_note', 'number_confirmed_by_source',
            ]);

            $request->update([
                'request_number' => $resolvedNumber,
                'customer_id' => $v['header']['customer_id'],
                'company_id' => $v['header']['company_id'] ?? $request->company_id,
                'vessel_id' => $v['header']['vessel_id'] ?? null,
                'pic_id' => $newPicId,
                'request_date' => $v['header']['request_date'],
                'ordered_by' => $v['header']['ordered_by'] ?? null,
                'notes' => $v['header']['notes'] ?? null,
                'number_needs_confirmation' => false,
                'number_conflict_note' => $conflictNote,
                'number_confirmed_by_source' => 'manual',
                'version' => $locked->version + 1,
            ]);

            // Items: cek price_options sebelum menghapus
            $incomingIds = collect($v['items'])->pluck('id')->filter()->all();
            $orphanItems = $request->items()->whereNotIn('id', $incomingIds)->get();
            foreach ($orphanItems as $removed) {
                if ($removed->priceOptions()->exists()) {
                    throw ValidationException::withMessages([
                        'items' => "Item #{$removed->id} memiliki opsi harga tersimpan dan tidak dapat dihapus.",
                    ]);
                }
                $removed->deleted_reason = 'Dihapus saat konfirmasi hasil ekstraksi';
                $removed->deleted_by = $httpRequest->user()?->id;
                $removed->save();
                $removed->delete(); // soft delete
            }

            foreach ($v['items'] as $itemData) {
                // Item tanpa master (mis. baris baru di review) tetap disinkronkan:
                // cocokkan per nama, buat nomor item otomatis bila belum ada.
                $itemId = $itemData['item_id'] ?? null;
                $unitId = $itemData['unit_id'] ?? null;
                $needsReview = $itemData['needs_review'] ?? false;

                if (! $itemId && filled($itemData['name_raw'] ?? null)) {
                    $resolution = $this->itemMaster->resolveOrCreate(
                        (string) $itemData['name_raw'],
                        $unitId,
                        null,
                        $itemData['spec'] ?? null,
                    );
                    $itemId = $resolution['item']->id;
                    $unitId ??= $resolution['item']->unit_id;
                    $needsReview = $needsReview || $resolution['created'];
                }

                $payload = [
                    'line_no' => $itemData['line_no'],
                    'name_raw' => $itemData['name_raw'],
                    'item_id' => $itemId,
                    'quantity' => $itemData['quantity'],
                    'unit_id' => $unitId,
                    'spec' => $itemData['spec'] ?? null,
                    'needs_review' => $needsReview,
                ];

                if (isset($itemData['id'])) {
                    RequestItem::where('id', $itemData['id'])->update($payload);
                } else {
                    RequestItem::create(array_merge($payload, [
                        'request_id' => $request->id,
                        'version' => 1,
                    ]));
                }
            }

            // Remarks sync ke kolom "Remark / Deskripsi" — pakai item_id, hapus remark bila spec kosong
            $remarkColumn = $request->remarkColumns()->where('label', 'Remark / Deskripsi')->first();
            if (! $remarkColumn) {
                $nextPos = (int) $request->remarkColumns()->max('position') + 1;
                $remarkColumn = $request->remarkColumns()->create([
                    'label' => 'Remark / Deskripsi',
                    'position' => $nextPos,
                    'print_on_quotation' => true,
                ]);
            }

            foreach ($v['items'] as $itemData) {
                $item = $request->items()->where('id', $itemData['id'] ?? -1)->first();
                if (! $item) {
                    continue;
                }

                $spec = $itemData['spec'] ?? null;
                if (empty($spec)) {
                    // Hanya hapus remark bila spec dikosongkan; jangan timpa remark kondisi dari parser.
                    $item->remarks()->where('column_id', $remarkColumn->id)->delete();
                }
                // Bila spec ada, biarkan remark kondisi existing (dari parser) — spec sudah tersimpan di item->spec.
            }
        });

        // Transisi status via service (catat status_histories + audit)
        $request->refresh();
        $this->statusService->transition($request->fresh(), 'in_pricing', $httpRequest->user(), null);

        $request->refresh();

        $this->auditLogger->record(
            'extraction.confirmed',
            $request,
            $request,
            ['extraction_status' => 'needs_review'],
            ['extraction_status' => 'in_pricing', 'number_confirmed_by_source' => 'manual', 'pic_id' => $newPicId],
            null
        );

        return redirect()->route('requests.index')
            ->with('success', 'Review disimpan. Request siap input harga — buka baris request lalu klik item untuk mengisi opsi harga.');
    }
}
