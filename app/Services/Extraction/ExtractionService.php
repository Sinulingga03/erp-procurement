<?php

namespace App\Services\Extraction;

use App\Models\Attachment;
use App\Models\Customer;
use App\Models\ExtractionRun;
use App\Models\Item;
use App\Models\ItemAlias;
use App\Models\Request as RequestModel;
use App\Models\RequestItem;
use App\Models\RequestItemRemark;
use App\Models\RequestRemarkColumn;
use App\Models\Unit;
use App\Models\User;
use App\Models\Vessel;
use App\Services\DocumentNumberService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;
use Illuminate\Validation\ValidationException;

class ExtractionService
{
    public function __construct(
        private readonly PdfTextExtractor $textExtractor,
        private readonly RequestPdfParser $pdfParser,
        private readonly ExcelTextExtractor $excelTextExtractor,
        private readonly ExcelRequestParser $excelParser,
        private readonly RequestNumberResolver $numberResolver,
        private readonly SpreadsheetGuard $spreadsheetGuard
    ) {}

    /**
     * Uploads a PR document (PDF/XLSX/XLS), runs extraction, creates Request & RequestItems, logs ExtractionRun.
     */
    public function processUploadedPdf(UploadedFile $file, User $user, ?int $customerId = null, ?int $vesselId = null): array
    {
        $startTime = hrtime(true);

        $ext = strtolower($file->getClientOriginalExtension());
        $isExcel = in_array($ext, ['xlsx', 'xls'], true);

        if ($isExcel) {
            $this->spreadsheetGuard->assertValid($file);
        }

        // 1. Store attachment file on private disk
        $sha256 = hash_file('sha256', $file->getRealPath());
        $subdir = $isExcel ? 'attachments/excel_sources' : 'attachments/pdf_sources';
        $storedPath = $file->store($subdir, 'local');

        $attachment = Attachment::create([
            'attachable_type' => RequestModel::class,
            'attachable_id'   => 0,
            'file_name'       => basename($storedPath),
            'file_path'       => $storedPath,
            'file_type'       => $file->getClientOriginalExtension(),
            'kind'            => 'source',
            'original_name'   => $file->getClientOriginalName(),
            'mime'            => $file->getClientMimeType(),
            'size'            => $file->getSize(),
            'sha256'          => $sha256,
            'is_private'      => true,
            'uploaded_by'     => $user->id,
        ]);

        $fullPath = Storage::disk('local')->path($storedPath);

        // 2. Extract text & parse
        try {
            if ($isExcel) {
                $rawText = $this->excelTextExtractor->extract($fullPath);
                $parsed = $this->excelParser->parse($fullPath);
            } else {
                $rawText = $this->textExtractor->extract($fullPath);
                $parsed = $this->pdfParser->parse($rawText);
            }
            $parseStatus = count($parsed['items']) > 0 ? 'success' : 'partial';
            $error = null;
        } catch (Throwable $e) {
            $rawText = '';
            $parsed = ['header' => [], 'items' => [], 'field_confidence' => []];
            $parseStatus = 'failed';
            $error = $e->getMessage();
        }

        $durationMs = (int) round((hrtime(true) - $startTime) / 1e6);

        // 3. Resolve Customer, Vessel, Request Number
        $requestNumber = $this->resolveRequestNumber(
            $parsed['header']['request_number'] ?? null,
            $file->getClientOriginalName()
        );

        $headerCustomerId = $customerId ?? $this->resolveCustomer($parsed['header']['customer'] ?? null);
        $headerVesselId   = $vesselId ?? $this->resolveVessel($parsed['header']['vessel'] ?? null);

        // Nomor PR selalu di-resolve agar sumber & skor tebakan tersimpan,
        // meskipun header sudah memberi customer/kapal.
        $numberResolution = $this->numberResolver->resolve($requestNumber);

        $resolvedCustomerId = $headerCustomerId ?? $numberResolution['customer_id'];
        $resolvedVesselId   = $headerVesselId   ?? $numberResolution['vessel_id'];

        // Blokir bila dokumen/nomor yang sama sudah dipegang PIC lain,
        // kecuali role manajemen-purchasing dan super-admin (tetap diberi peringatan).
        // PIC yang sama tetap boleh mengunggah ulang → nomor diberi suffix.
        $duplicateOwner = $this->guardDuplicateOwnership($requestNumber, $sha256, $user, $attachment, $storedPath);

        $conflictNote = $this->detectNumberConflict(
            $parsed['header'] ?? [],
            $resolvedCustomerId,
            $resolvedVesselId,
            $numberResolution
        );

        if ($duplicateOwner !== null) {
            $ownerWarning = "Nomor request {$duplicateOwner['request_number']} sudah dimiliki oleh PIC lain: {$duplicateOwner['pic_name']}.";
            $conflictNote = trim(($conflictNote ? $conflictNote . ' ' : '') . $ownerWarning);
        }

        $numberNeedsConfirmation = $conflictNote !== null
            || $numberResolution['needs_confirmation']
            || ($numberResolution['customer_id'] === null && $resolvedCustomerId === null);

        // If still not resolved, try to infer from ordered_by (e.g. "S Hermes" → vessel Hermes → customer)
        if (! $resolvedCustomerId || ! $resolvedVesselId) {
            [$infCustomerId, $infVesselId] = $this->resolveFromOrderedBy(
                $parsed['header']['ordered_by'] ?? null,
                $parsed['header']['customer'] ?? null,
                $parsed['header']['vessel'] ?? null
            );
            $resolvedCustomerId = $resolvedCustomerId ?? $infCustomerId;
            $resolvedVesselId   = $resolvedVesselId   ?? $infVesselId;
        }

        // Perusahaan tidak ditebak. Bila header & nomor PR tidak memberi kode yang pasti,
        // customer_id dibiarkan kosong dan user memilih di layar review.
        // Kecuali: kapal sudah teridentifikasi — master kapal menyimpan pemiliknya,
        // jadi pelanggan diturunkan dari kapal (mis. NPS → MEGA MAROCI LINES).
        // Perusahaan pemegang request: dari kode perusahaan pada nomor (mis. SIM/TIP/CJA).
        $companyId = null;
        $companyCode = $numberResolution['company_code'] ?? null;
        if ($companyCode) {
            $companyId = \App\Models\Company::where('code', $companyCode)
                ->where('is_active', true)->value('id');
        }

        if (! $resolvedCustomerId && $resolvedVesselId) {
            $ownerId = \App\Models\Vessel::whereKey($resolvedVesselId)->value('customer_id');
            if ($ownerId) {
                $resolvedCustomerId = (int) $ownerId;
            }
        }

        $requestDate = $parsed['header']['request_date'] ?? now()->toDateString();

        $year = now()->year;
        $seq = RequestModel::whereYear('request_date', $year)->count() + 1;
        if ($requestNumber === null) {
            $requestNumber = sprintf('REQ-%s-%04d', $year, $seq);
        }

        // Tetapkan nomor unik. Jika PIC yang sama sudah punya nomor ini (apa pun customer-nya),
        // tambahkan suffix -1, -2... Jika PIC lain punya, guardDuplicateOwnership sudah memblokir.
        $originalBase = preg_match('/^(.*)-\d{1,3}$/', $requestNumber, $m) ? $m[1] : $requestNumber;
        $dupCount = 1;
        while (true) {
            $samePic = RequestModel::withTrashed()
                ->where('request_number', $requestNumber)
                ->where('pic_id', $user->id)
                ->exists();
            $sameCustomer = $resolvedCustomerId !== null
                && RequestModel::withTrashed()
                    ->where('customer_id', $resolvedCustomerId)
                    ->where('request_number', $requestNumber)
                    ->exists();
            if (! $samePic && ! $sameCustomer) {
                break;
            }
            $requestNumber = $originalBase . '-' . $dupCount;
            $dupCount++;
        }

        $orderedBy = $parsed['header']['ordered_by'] ?? null;
        $notes = $parsed['header']['notes'] ?? ('Ekstraksi dari file: ' . $file->getClientOriginalName());

        // 4. Create Request and items in DB transaction
        $request = DB::transaction(function () use (
            $resolvedCustomerId, $companyId, $resolvedVesselId, $requestNumber, $requestDate,
            $orderedBy, $attachment, $user, $notes, $parsed, $parseStatus,
            $rawText, $durationMs, $error, $numberResolution,
            $numberNeedsConfirmation, $conflictNote, $duplicateOwner
        ) {
            $req = RequestModel::create([
                'request_number'                 => $requestNumber,
                'customer_id'                    => $resolvedCustomerId,
                'company_id'                     => $companyId,
                'vessel_id'                      => $resolvedVesselId,
                'pic_id'                         => $user->id,
                'ordered_by'                     => $orderedBy,
                'request_date'                   => $requestDate,
                'source_attachment_id'           => $attachment->id,
                'status'                         => 'draft',
                'extraction_status'              => 'needs_review',
                'version'                        => 1,
                'notes'                          => $notes,
                'number_source'                  => $numberResolution['source'] ?? null,
                'number_confidence'              => $numberResolution['confidence'] ?? null,
                'number_needs_confirmation'      => $numberNeedsConfirmation,
                'number_conflict_note'           => $conflictNote,
            ]);

            // Link polymorphic attachment
            $attachment->update([
                'attachable_type' => RequestModel::class,
                'attachable_id'   => $req->id,
            ]);

            // Create RequestItems
            $createdItems = [];
            foreach ($parsed['items'] as $itemData) {
                $matchedItem = $this->resolveItem($itemData['name_raw']);
                $unitId = $this->resolveUnit($itemData['unit']);

                // Parser sudah merangkum maker/part/ROB/App/remark ke dalam `spec`;
                // di sini hanya menambahkan kategori sebagai konteks.
                $combinedSpec = $itemData['spec'] ?? null;
                if (!empty($itemData['category'])) {
                    $combinedSpec = trim("Cat: {$itemData['category']}" . ($combinedSpec ? " | {$combinedSpec}" : ''));
                }

                $item = RequestItem::create([
                    'request_id'   => $req->id,
                    'line_no'      => $itemData['line_no'],
                    'name_raw'     => $itemData['name_raw'],
                    'item_id'      => $matchedItem?->id,
                    'quantity'     => $itemData['quantity'] ?? 1,
                    'unit_id'      => $unitId ?? $matchedItem?->unit_id,
                    'spec'         => $combinedSpec,
                    'needs_review' => $matchedItem === null || ($itemData['confidence'] < 0.7),
                    'version'      => 1,
                ]);

                // Persist remark from parser (fallback to combinedSpec) into "Remark / Deskripsi" column
                $remarkValue = $itemData['remark'] ?? $combinedSpec;
                if (!empty($remarkValue)) {
                    $createdItems[] = ['item' => $item, 'value' => $remarkValue];
                }
            }

            // Sync remarks to "Remark / Deskripsi" column
            if (!empty($createdItems)) {
                $remarkColumn = $req->remarkColumns()->where('label', 'Remark / Deskripsi')->first();
                if (!$remarkColumn) {
                    $nextPos = (int) $req->remarkColumns()->max('position') + 1;
                    $remarkColumn = $req->remarkColumns()->create([
                        'label'              => 'Remark / Deskripsi',
                        'position'           => $nextPos,
                        'print_on_quotation' => true,
                    ]);
                }
                foreach ($createdItems as $data) {
                    $data['item']->remarks()->updateOrCreate(
                        ['column_id' => $remarkColumn->id],
                        ['value' => $data['value']]
                    );
                }
            }

            // Record ExtractionRun
            ExtractionRun::create([
                'request_id'       => $req->id,
                'attachment_id'    => $attachment->id,
                'method'           => 'text',
                'parser_version'   => 'v1.0.0',
                'status'           => $parseStatus,
                'raw_output'       => [
                    'text_preview'        => mb_substr($rawText, 0, 500),
                    'item_count'          => count($parsed['items'] ?? []),
                    'header_keys'         => array_keys($parsed['header'] ?? []),
                    'request_number_resolution' => $numberResolution,
                    'duplicate_owner'     => $duplicateOwner,
                ],
                'field_confidence' => $parsed['field_confidence'] ?? [],
                'duration_ms'      => $durationMs,
                'error'            => $error,
            ]);

            return $req;
        });

        return [
            'request'        => $request->fresh(['items.item', 'items.unit', 'customer', 'vessel']),
            'attachment'     => $attachment,
            'status'         => $parseStatus,
            'items_count'    => count($parsed['items']),
            'confidence'     => $parsed['field_confidence'],
            'duration_ms'    => $durationMs,
        ];
    }

    /**
     * Cegah PIC lain memakai nomor/dokumen yang sudah ada,
     * kecuali role super-admin & manajemen-purchasing (kembalikan info pemilik untuk peringatan).
     * PIC pemilik nomor yang sama tetap boleh unggah ulang (diberi suffix).
     */
    private function guardDuplicateOwnership(
        ?string $requestNumber,
        string $sha256,
        User $user,
        Attachment $attachment,
        string $storedPath
    ): ?array {
        $duplicateNumber = $requestNumber !== null
            ? RequestModel::query()
                ->where('request_number', $requestNumber)
                ->where('pic_id', '!=', $user->id)
                ->select('id', 'request_number', 'pic_id')
                ->first()
            : null;

        $duplicateFile = null;
        if (! $duplicateNumber && $sha256 !== '') {
            $duplicateFile = DB::table('attachments')
                ->join('requests', function ($join) {
                    $join->on('requests.id', '=', 'attachments.attachable_id')
                        ->where('attachments.attachable_type', RequestModel::class);
                })
                ->where('attachments.sha256', $sha256)
                ->whereNull('requests.deleted_at')
                ->where('requests.pic_id', '!=', $user->id)
                ->select('requests.id', 'requests.request_number', 'requests.pic_id')
                ->first();
        }

        $conflict = $duplicateNumber ?? $duplicateFile;
        if (! $conflict) {
            return null;
        }

        $ownerName = User::whereKey($conflict->pic_id)->value('name') ?? 'PIC lain';
        $ownerNumber = $conflict->request_number;

        if ($user->hasAnyRole(['super-admin', 'manajemen-purchasing'])) {
            return [
                'request_id'     => (int) $conflict->id,
                'request_number' => $ownerNumber,
                'pic_id'         => (int) $conflict->pic_id,
                'pic_name'       => $ownerName,
                'matched_by'     => $duplicateNumber ? 'number' : 'file',
            ];
        }

        // Bersihkan berkas & baris attachment agar tidak menjadi orphan.
        $attachment->delete();
        Storage::disk('local')->delete($storedPath);

        $reason = $duplicateNumber
            ? "Nomor {$requestNumber} sudah dipakai pada request {$ownerNumber} milik {$ownerName}."
            : "Dokumen ini sudah pernah diunggah pada request {$ownerNumber} milik {$ownerName}.";

        throw ValidationException::withMessages([
            'file' => $reason . ' PIC lain tidak boleh memakai nomor/dokumen yang sama. Buka request lama atau minta admin memindahkan PIC.',
        ]);
    }

    /**
     * Bandingkan teks header PDF dengan hasil resolusi nomor.
     * Bila nama perusahaan/kapal di dokumen berbeda dari yang ditebak, minta konfirmasi.
     */
    private function detectNumberConflict(array $header, ?int $customerId, ?int $vesselId, array $resolution): ?string
    {
        $notes = [];

        $headerCustomer = trim((string) ($header['customer'] ?? ''));
        if ($headerCustomer !== '' && $customerId !== null) {
            $resolvedName = Customer::whereKey($customerId)->value('name');
            if ($resolvedName && ! $this->namesLooselyMatch($headerCustomer, $resolvedName)) {
                $notes[] = "Header menyebut pelanggan \"{$headerCustomer}\" tetapi nomor PR mengarah ke \"{$resolvedName}\".";
            }
        }

        $headerVessel = trim((string) ($header['vessel'] ?? ''));
        if ($headerVessel !== '' && $vesselId !== null) {
            $resolvedVessel = Vessel::whereKey($vesselId)->value('name');
            if ($resolvedVessel && ! $this->namesLooselyMatch($headerVessel, $resolvedVessel)) {
                $notes[] = "Header menyebut kapal \"{$headerVessel}\" tetapi hasil resolusi \"{$resolvedVessel}\".";
            }
        }

        if ($resolution['source'] === 'ambiguous_dst') {
            $notes[] = 'Nomor pola DST tidak mengidentifikasi perusahaan/kapal; pilih manual.';
        }

        return $notes === [] ? null : implode(' ', $notes);
    }

    private function namesLooselyMatch(string $a, string $b): bool
    {
        $normalize = fn (string $v) => preg_replace('/[^a-z0-9]/', '', strtolower($v)) ?? '';
        $na = $normalize($a);
        $nb = $normalize($b);

        if ($na === '' || $nb === '') {
            return true;
        }

        if (str_contains($na, $nb) || str_contains($nb, $na)) {
            return true;
        }

        $tokensA = array_values(array_filter(explode(' ', preg_replace('/[^a-z0-9 ]/', ' ', strtolower($a)) ?? '')));
        $tokensB = array_values(array_filter(explode(' ', preg_replace('/[^a-z0-9 ]/', ' ', strtolower($b)) ?? '')));
        $stop = ['pt', 'cv', 'ud', 'pd', 'kapal', 'km', 'mv', 'mt', 'ship', 's'];

        $tokensA = array_diff($tokensA, $stop);
        $tokensB = array_diff($tokensB, $stop);

        $shared = array_intersect($tokensA, $tokensB);

        return count($shared) >= 1;
    }

    /** Header number first, then filename (common filenames: PR_SMP_HRM_10_26_000210.pdf). */
    private function resolveRequestNumber(?string $number, string $originalName): ?string
    {
        $number = trim((string) $number);
        if ($number !== '') {
            return $number;
        }

        $filename = pathinfo($originalName, PATHINFO_FILENAME);
        if (preg_match('/\\b(?:PR|REQ|MR)[-_\\/][A-Z0-9][A-Z0-9._\\/-]{5,}\\b/i', $filename, $match)) {
            return strtoupper(str_replace('_', '/', $match[0]));
        }

        return null;
    }

    private function resolveCustomer(?string $name): ?int
    {
        if (! $name) return null;
        $cust = Customer::where('name', 'like', "%{$name}%")->first();
        return $cust?->id;
    }

    private function resolveVessel(?string $name): ?int
    {
        if (! $name) return null;

        $name = trim(preg_replace('/\s+/', ' ', $name));
        if ($name === '') return null;

        // Varian nama: apa adanya, angka→romawi, romawi→angka ("Megan Zouves 1" ↔ "Megan Zouves I")
        $variants = array_values(array_unique(array_filter([
            $name,
            $this->vesselNumeralToRoman($name),
            $this->vesselRomanToNumeral($name),
        ])));

        // 1. Cocok persis (case-insensitive)
        foreach ($variants as $variant) {
            $vessel = Vessel::whereRaw('LOWER(name) = ?', [mb_strtolower($variant)])->first();
            if ($vessel) {
                return $vessel->id;
            }
        }

        // 2. Cocok sebagian
        foreach ($variants as $variant) {
            $vessel = Vessel::where('name', 'like', "%{$variant}%")->first();
            if ($vessel) {
                return $vessel->id;
            }
        }

        return null;
    }

    /** "Megan Zouves 1" → "Megan Zouves I" */
    private function vesselNumeralToRoman(string $name): string
    {
        return preg_replace_callback('/\s(\d{1,2})$/', function ($m) {
            $map = [1 => 'I', 2 => 'II', 3 => 'III', 4 => 'IV', 5 => 'V', 6 => 'VI',
                7 => 'VII', 8 => 'VIII', 9 => 'IX', 10 => 'X', 11 => 'XI', 12 => 'XII'];
            $n = (int) $m[1];

            return isset($map[$n]) ? ' ' . $map[$n] : $m[0];
        }, $name) ?? $name;
    }

    /** "Megan Zouves I" → "Megan Zouves 1" */
    private function vesselRomanToNumeral(string $name): string
    {
        return preg_replace_callback('/\s(XII|XI|X|IX|VIII|VII|VI|V|IV|III|II|I)$/', function ($m) {
            $map = ['I' => 1, 'II' => 2, 'III' => 3, 'IV' => 4, 'V' => 5, 'VI' => 6,
                'VII' => 7, 'VIII' => 8, 'IX' => 9, 'X' => 10, 'XI' => 11, 'XII' => 12];

            return ' ' . ($map[$m[1]] ?? $m[1]);
        }, $name) ?? $name;
    }

    private function resolveItem(string $nameRaw): ?Item
    {
        $normalized = strtolower(trim(preg_replace('/[^a-z0-9]/i', '', $nameRaw)));
        if ($normalized === '') return null;

        // 1. Exact alias match
        $alias = ItemAlias::where('alias_normalized', $normalized)->first();
        if ($alias) {
            return $alias->item;
        }

        // 2. Direct name match
        $direct = Item::where('name', 'like', "%{$nameRaw}%")->first();
        if ($direct) {
            return $direct;
        }

        return null;
    }

    private function resolveUnit(?string $unitName): ?int
        {
            if (! $unitName) return null;

            $normalized = strtoupper(trim($unitName));

            // 1. Exact match by code (master data)
            $byCode = Unit::where('code', $normalized)->where('is_active', true)->first();
            if ($byCode) {
                return $byCode->id;
            }

            // 2. Exact match by name (master data)
            $byName = Unit::where('name', $normalized)->where('is_active', true)->first();
            if ($byName) {
                return $byName->id;
            }

            // 3. Alias map fallback (legacy codes/aliases)
            $map = [
                'PCS'    => 'Piece / Buah',
                'PC'     => 'Piece / Buah',
                'BH'     => 'Buah',
                'BUAH'   => 'Buah',
                'ROLL'   => 'Roll',
                'ROL'    => 'Roll',
                'PAIL'   => 'Pail / Ember',
                'M'      => 'Meter',
                'MTR'    => 'Meter',
                'KG'     => 'Kilogram',
                'L'      => 'Liter',
                'LTR'    => 'Liter',
                'SET'    => 'Set',
                'BOX'    => 'Box / Dus',
                'DUS'    => 'Box / Dus',
                'BAR'    => 'Batang / Lonjor',
                'BTL'    => 'Botol / Bottle',
                'CAN'    => 'Kaleng / Can',
                'COIL'   => 'Coil / Kumparan',
                'DRM'    => 'Drum',
                'IBC'    => 'IBC Tank',
                'LBR'    => 'Lembar / Sheet',
                'LOT'    => 'Lot',
                'LUMPSUM'=> 'Lumpsum',
                'M2'     => 'Meter persegi',
                'ORG'    => 'Orang',
                'PAK'    => 'Pak / Kemasan',
                'PRS'    => 'Pasang / Pair',
                'RIM'    => 'Rim',
                'STR'    => 'Strip',
                'TRP'    => 'Trip',
                'TUB'    => 'Tube',
                'UNIT'   => 'Unit (sistem/aset)',
                'DZN'    => 'Lusin / Dozen',
                'GR'     => 'Gram',
                'GRS'    => 'Gross',
                'HARI'   => 'Hari',
                'JAM'    => 'Jam',
                'JASA'   => 'Jasa / Pekerjaan',
                'TON'    => 'Ton',
            ];

            $target = $map[$normalized] ?? $unitName;
            $unit = Unit::where('name', 'like', "%{$target}%")->where('is_active', true)->first();

            return $unit?->id;
        }

    /**
     * Infer customer & vessel from ordered_by string (e.g. "S Hermes" → vessel Hermes → customer).
     * Returns [customerId, vesselId] (either may be null).
     */
    private function resolveFromOrderedBy(?string $orderedBy, ?string $parsedCustomer = null, ?string $parsedVessel = null): array
    {
        if (! $orderedBy) return [null, null];

        $normalized = strtolower(trim($orderedBy));
        // Remove common prefixes like "S ", "MV ", "MT ", "KRI "
        $normalized = preg_replace('/^(s|mv|mt|kri)\s+/i', '', $normalized);

        // Try vessel name match (contains normalized)
        $vessel = Vessel::query()->firstWhere(fn ($q) => $q->whereRaw('LOWER(name) LIKE ?', ["%{$normalized}%"])
            ->orWhereRaw('LOWER(name) LIKE ?', ["%{$orderedBy}%"]));

        if ($vessel) {
            return [$vessel->customer_id, $vessel->id];
        }

        // Try email domain if ordered_by contains @
        if (str_contains($orderedBy, '@')) {
            $domain = strtolower(substr(strrchr($orderedBy, '@'), 1));
            $customer = Customer::whereRaw('LOWER(email) LIKE ?', ["%{$domain}%"])->first();
            if ($customer) {
                return [$customer->id, null];
            }
        }

        // Try customer name contains (loose)
        $customer = Customer::whereRaw('LOWER(name) LIKE ?', ["%{$normalized}%"])->first();
        if ($customer) {
            return [$customer->id, null];
        }

        return [null, null];
    }
}