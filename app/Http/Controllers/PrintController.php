<?php

namespace App\Http\Controllers;

use App\Models\Attachment;
use App\Models\Company;
use App\Models\CustomerInvoice;
use App\Models\CustomerPo;
use App\Models\DeliveryOrder;
use App\Models\GoodsReceipt;
use App\Models\Quotation;
use App\Models\Request as RequestModel;
use App\Models\TukarFaktur;
use App\Models\User;
use App\Models\VendorInvoice;
use App\Models\VendorPo;
use App\Models\VendorPr;
use App\Models\VendorQuotation;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PrintController extends Controller
{
    public function request(Request $request): Response
    {
        $req = RequestModel::with([
            'customer',
            'company',
            'vessel',
            'pic',
            'items.item.unit',
        ])->findOrFail($request->route('request'));

        $this->authorize('view', $req);

        return Inertia::render('Print/Request', [
            'request' => $req,
            'company' => $req->company ?? Company::where('is_active', true)->orderBy('id')->first(),
        ]);
    }

    /**
     * Cetak Quotation A4 untuk request yang harganya sudah disetujui.
     * Tidak butuh baris tabel `quotations`: dokumen dibentuk dari request +
     * opsi harga terpilih (termasuk pajak).
     */
    public function requestQuotation(Request $httpRequest): Response
    {
        $req = RequestModel::with([
            'customer',
            'company',
            'vessel',
            'pic',
            'items.item.unit',
            'items.unit',
            'items.priceOptions.taxRate',
            'items.remarks.column',
            'remarkColumns',
        ])->findOrFail($httpRequest->route('request'));

        $this->authorize('view', $req);

        abort_unless(
            in_array($req->extraction_status, ['approved', 'sent', 'complete'], true),
            422,
            'Quotation hanya bisa dicetak setelah harga disetujui.'
        );

        // Nomor quotation opsional dari query string (?quotation_number=...), untuk cetak sementara.
        $customQuotationNumber = $httpRequest->query('quotation_number');
        $quotationNumber = ($customQuotationNumber !== null && $customQuotationNumber !== '')
            ? $customQuotationNumber
            : ('Q-'.$req->request_number);

        // Kop surat mengikuti perusahaan (PT/CV) yang dipilih saat review.
        $company = $req->company ?? Company::where('is_active', true)->orderBy('id')->first();

        $subtotal = 0.0;
        $taxAmount = 0.0;
        $items = [];

        // Hanya kolom remark yang di-ON (print_on_quotation = 1) yang ikut tercetak.
        $printRemarkColumns = $req->remarkColumns->where('print_on_quotation', true);
        $printRemarkColumnIds = $printRemarkColumns->pluck('id')->map(fn ($id) => (int) $id)->all();

        foreach ($req->items->values() as $index => $item) {
            $option = $item->priceOptions->firstWhere('is_selected', true) ?? $item->priceOptions->first();
            $gross = (float) ($option->cost_price ?? 0);
            $rate = (float) ($option?->taxRate?->rate ?? 0);
            $includes = (bool) ($option?->price_includes_tax ?? false);

            // Markup sesuai request (default 10% jika null)
            $gross = (float) ($option->cost_price ?? 0) * (1 + (float) ($req->markup_pct ?? 10) / 100);

            // Diskon per opsi (persen) dipotong dari harga setelah markup
            $discountPct = (float) ($option->discount_pct ?? 0);
            $discountAmount = $gross * ($discountPct / 100);
            $gross -= $discountAmount;

            if ($includes && $rate > 0) {
                $dpp = $gross / (1 + $rate);
                $tax = $gross - $dpp;
            } else {
                $dpp = $gross;
                $tax = $gross * $rate;
            }

            $qty = (float) $item->quantity;
            $subtotal += $dpp * $qty;
            $taxAmount += $tax * $qty;

            $selectedOpt = $option; // line 85: first selected or first
            $headerAvail = $selectedOpt?->availability ?: ($item->availability ?? ($item->lead_time ? 'Indent' : 'Ready'));
            $headerLead = ($selectedOpt?->availability === 'indent')
                ? ($selectedOpt->lead_time_days ?? $item->lead_time)
                : $item->lead_time;
            $headerLeadUnit = ($selectedOpt?->availability === 'indent')
                ? ($selectedOpt->lead_time_unit ?? $item->lead_time_unit ?? 'hari')
                : ($item->lead_time_unit ?? 'hari');

            $remarkText = collect($item->remarks)
                ->filter(fn ($r) => in_array((int) $r->column_id, $printRemarkColumnIds, true))
                ->filter(fn ($r) => (bool) $r->print_on_quotation)
                ->map(fn ($r) => trim((string) $r->value))
                ->filter(fn ($v) => $v !== '')
                ->implode(' | ');

            $items[] = [
                'line_no' => $item->line_no,
                'sub_line' => $item->sub_line,
                'quantity' => $qty,
                'unit_price' => round($dpp, 2),
                'total_price' => round($dpp * $qty, 2),
                'availability' => $headerAvail,
                'lead_time' => $headerLead,
                'lead_time_unit' => $headerLeadUnit,
                'remark' => $remarkText,
                'item' => [
                    'name' => $item->item?->name ?? $item->name_raw,
                    'code' => $item->item?->code,
                    'unit' => ['code' => $item->unit?->code ?? $item->item?->unit?->code ?? '-'],
                ],
            ];
        }

        $subtotal = round($subtotal, 2);
        $taxAmount = round($taxAmount, 2);
        $total = round($subtotal + $taxAmount, 2);
        $effectiveRate = $subtotal > 0 ? round($taxAmount / $subtotal * 100, 2) : 0;

        $payload = [
            'quotation_number' => '',
            'quotation_date' => optional($req->updated_at)->toDateString(),
            'status' => 'approved',
            'notes' => $req->notes,
            'remark_label' => $printRemarkColumns->first()->label ?? null,
            'company' => $company,
            'request' => [
                'request_number' => $req->request_number,
                'customer' => $req->customer,
                'vessel' => $req->vessel,
                'ordered_by' => $req->ordered_by,
            ],
            'currentRevision' => [[
                'revision_number' => 1,
                'pic' => $req->pic,
                'company' => $company,
                'items' => $items,
                'total' => $total,
            ]],
        ];

        return Inertia::render('Print/Quotation', [
            'quotation' => $payload,
            'totals' => [
                'subtotal' => $subtotal,
                'taxRate' => $effectiveRate,
                'taxAmount' => $taxAmount,
                'total' => $total,
            ],
        ]);
    }

    public function quotation(Request $request): Response
    {
        $quotation = Quotation::with([
            'request.customer',
            'request.vessel',
            'request.pic',
            'company',
            'pic',
            'currentRevision.items.item.unit',
            'currentRevision.items.priceOption',
        ])->findOrFail($request->route('quotation'));

        return Inertia::render('Print/Quotation', [
            'quotation' => $quotation,
        ]);
    }

    public function customerPo(Request $request): Response
    {
        $po = CustomerPo::with([
            'customer',
            'vessel',
            'quotation.company',
            'quotation.pic',
            'items.item.unit',
        ])->findOrFail($request->route('customerPo'));

        return Inertia::render('Print/CustomerPo', [
            'customerPo' => $po,
        ]);
    }

    public function vendorPr(Request $request): Response
    {
        $pr = VendorPr::with([
            'customerPo.customer',
            'customerPo.vessel',
            'requestedBy',
            'items.item.unit',
        ])->findOrFail($request->route('vendorPr'));

        return Inertia::render('Print/VendorPr', [
            'vendorPr' => $pr,
        ]);
    }

    public function vendorQuotation(Request $request): Response
    {
        $q = VendorQuotation::with([
            'vendor',
            'vendorPr.customerPo.customer',
            'vendorPr.requestedBy',
            'currentRevision.items.item.unit',
        ])->findOrFail($request->route('vendorQuotation'));

        return Inertia::render('Print/VendorQuotation', [
            'vendorQuotation' => $q,
        ]);
    }

    public function vendorPo(Request $request): Response
    {
        $po = VendorPo::with([
            'company',
            'vendor',
            'vendorQuotation.vendorPr.customerPo.customer',
            'customerPo.customer',
            'customerPo.vessel',
            'items.item.unit',
        ])->findOrFail($request->route('vendorPo'));

        return Inertia::render('Print/VendorPo', [
            'vendorPo' => $po,
        ]);
    }

    public function goodsReceipt(Request $request): Response
    {
        $gr = GoodsReceipt::with([
            'vendorPo.vendor',
            'vendorPo.company',
            'vendorPo.customerPo.customer',
            'receivedBy',
            'items.item.unit',
            'items.vendorPoItem',
        ])->findOrFail($request->route('goodsReceipt'));

        return Inertia::render('Print/GoodsReceipt', [
            'goodsReceipt' => $gr,
        ]);
    }

    public function vendorInvoice(Request $request): Response
    {
        $invoice = VendorInvoice::with([
            'vendor',
            'vendorPo.company',
            'vendorPo.customerPo.customer',
            'vendorPo.items.item.unit',
            'tukarFakturs',
        ])->findOrFail($request->route('vendorInvoice'));

        return Inertia::render('Print/VendorInvoice', [
            'vendorInvoice' => $invoice,
        ]);
    }

    public function tukarFaktur(Request $request): Response
    {
        $tf = TukarFaktur::with([
            'company',
            'vendor',
            'vendorInvoice.vendorPo',
            'documents',
            'payments',
        ])->findOrFail($request->route('tukarFaktur'));

        return Inertia::render('Print/TukarFaktur', [
            'tukarFaktur' => $tf,
        ]);
    }

    public function deliveryOrder(Request $request): Response
    {
        $do = DeliveryOrder::with([
            'company',
            'customer',
            'vessel',
            'customerPo.vessel',
            'customerPo.customer',
            'items.item.unit',
            'items.customerPoItem',
        ])->findOrFail($request->route('deliveryOrder'));

        return Inertia::render('Print/DeliveryOrder', [
            'deliveryOrder' => $do,
        ]);
    }

    public function customerInvoice(Request $request): Response
    {
        $invoice = CustomerInvoice::with([
            'company',
            'customer',
            'deliveryOrder.vessel',
            'deliveryOrder.customerPo',
            'items.item.unit',
        ])->findOrFail($request->route('customerInvoice'));

        return Inertia::render('Print/CustomerInvoice', [
            'customerInvoice' => $invoice,
        ]);
    }

    /**
     * PDF: Lembar Pembanding Harga Vendor (RFQ) — dibangun dengan Dompdf.
     * Dapat diakses saat request sudah memiliki minimal 1 opsi harga.
     * Query: ?format=pdf  → download PDF; default → preview HTML.
     */
    public function requestRfq(Request $httpRequest)
    {
        $req = RequestModel::with([
            'customer',
            'company',
            'vessel',
            'pic',
            'items' => fn ($q) => $q->orderBy('line_no')->orderByRaw('COALESCE(sub_line, "")'),
            'items.item.unit',
            'items.unit',
            'items.pic:id,name',
            'items.priceOptions.vendor',
            'items.priceOptions.taxRate',
            'items.priceOptions.attachments',
            'items.remarks.column',
            'remarkColumns',
        ])->findOrFail($httpRequest->route('request'));

        $this->authorize('view', $req);

        // Ambil kolom remark yang print_on_quotation = 1
        $printRemarkColumns = $req->remarkColumns->where('print_on_quotation', true);
        $printRemarkColumnIds = $printRemarkColumns->pluck('id')->map(fn ($id) => (int) $id)->all();

        // Filter per PIC jika disediakan
        $picId = $httpRequest->query('pic_id');
        $filterPicId = $picId !== null && $picId !== '' ? (int) $picId : null;
        $itemsCollection = $req->items;
        if ($filterPicId !== null) {
            $itemsCollection = $itemsCollection->filter(function ($item) use ($filterPicId, $req) {
                $effectivePic = $item->pic_id ?? $req->pic_id;

                return (int) $effectivePic === $filterPicId;
            })->values();
        }

        $items = [];
        $isApproved = in_array($req->extraction_status, ['approved', 'sent', 'complete'], true);
        $markupRate = $isApproved ? 1 + (float) ($req->markup_pct ?? 10) / 100 : 1.00;

        foreach ($itemsCollection->values() as $index => $item) {
            $displayNo = $item->line_no.($item->sub_line ? '.'.$item->sub_line : '');
            $options = $item->priceOptions->sortBy([['is_selected', 'desc'], ['vendor_id', 'asc']])->values();

            $remarkText = collect($item->remarks)
                ->filter(fn ($r) => in_array((int) $r->column_id, $printRemarkColumnIds, true))
                ->filter(fn ($r) => (bool) $r->print_on_quotation)
                ->map(fn ($r) => trim((string) $r->value))
                ->filter(fn ($v) => $v !== '')
                ->implode(' | ');

            $selectedOption = $options->firstWhere('is_selected', true);
            $headerAvail = $selectedOption?->availability ?: ($item->availability ?? ($item->lead_time ? 'Indent' : 'Ready'));
            $headerLead = ($selectedOption?->availability === 'indent')
                ? ($selectedOption->lead_time_days ?? $item->lead_time)
                : $item->lead_time;
            $headerLeadUnit = ($selectedOption?->availability === 'indent')
                ? ($selectedOption->lead_time_unit ?? $item->lead_time_unit ?? 'hari')
                : ($item->lead_time_unit ?? 'hari');

            $items[] = [
                'index' => $displayNo,
                'item_name' => $item->item?->name ?? $item->name_raw,
                'item_code' => $item->item?->code ?? '-',
                'spec' => $item->spec ?? '-',
                'qty' => (float) $item->quantity,
                'unit' => $item->unit?->code ?? $item->item?->unit?->code ?? '-',
                'availability' => $headerAvail,
                'lead_time' => $headerLead,
                'lead_time_unit' => $headerLeadUnit,
                'remark' => $remarkText,
                'category' => $item->item?->category ?? 'Lainnya',
                'options' => $options->map(function ($opt) use ($item, $markupRate, $req) {
                    $baseCost = (float) ($opt->cost_price ?? 0);
                    $gross = $baseCost * $markupRate;
                    $discountPct = (float) ($opt->discount_pct ?? 0);
                    $discountAmount = $gross * ($discountPct / 100);
                    $gross -= $discountAmount;
                    $rate = (float) ($opt?->taxRate?->rate ?? 0);
                    $includes = (bool) ($opt?->price_includes_tax ?? false);
                    if ($includes && $rate > 0) {
                        $dpp = $gross / (1 + $rate);
                        $tax = $gross - $dpp;
                    } else {
                        $dpp = $gross;
                        $tax = $gross * $rate;
                    }
                    $qty = (float) $item->quantity;

                    return [
                        'is_selected' => (bool) $opt->is_selected,
                        'vendor' => $opt->vendor?->name ?? '-',
                        'label' => $opt->label ?? '',
                        'brand' => $opt->brand ?? '-',
                        'availability' => $opt->availability ?? '-',
                        'base_cost' => round($baseCost * $qty, 2),
                        'cost_price' => round($gross, 2),
                        'discount_pct' => $discountPct,
                        'discount' => round($discountAmount, 2),
                        'price_includes_tax' => $includes,
                        'tax_rate' => $rate,
                        'dpp' => round($dpp, 2),
                        'tax' => round($tax, 2),
                        'total_price' => round(($dpp + $tax) * $qty, 2),
                        'lead_time_days' => $opt->lead_time_days ?? '-',
                        'lead_time_unit' => $opt->lead_time_unit ?? 'hari',
                        'note' => $opt->note ?? '-',
                        'attachment' => $this->rfqAttachmentPayload($opt->attachments->first(), $req->id, $opt->id),
                    ];
                })->values()->all(),
            ];
        }

        $company = $req->company ?? Company::where('is_active', true)->orderBy('id')->first();
        $today = now()->toDateString();

        $rfqPic = $filterPicId !== null
            ? User::find($filterPicId)
            : $req->pic;

        // Summary stats untuk dashboard
        $selectedOptions = collect($items)->map(fn ($it) => collect($it['options'])->firstWhere('is_selected', true))->filter();
        $totalValue = $selectedOptions->sum('total_price');
        $uniqueVendors = $selectedOptions->pluck('vendor')->filter(fn ($v) => $v !== '-')->unique()->count();
        $largestItem = collect($items)->map(function ($it) {
            $sel = collect($it['options'])->firstWhere('is_selected', true);

            return $sel ? ['name' => $it['item_name'], 'index' => $it['index'], 'total' => $sel['total_price']] : null;
        })->filter()->sortByDesc('total')->first();

        // Group by category
        $grouped = collect($items)->groupBy(fn ($it) => $it['category'] ?: 'Lainnya');

        $data = [
            'request' => $req,
            'rfqPic' => $rfqPic,
            'company' => $company,
            'items' => $items,
            'grouped' => $grouped,
            'summary' => [
                'total_value' => $totalValue,
                'total_items' => count($items),
                'vendor_count' => $uniqueVendors,
                'largest_item' => $largestItem,
            ],
            'today' => $today,
        ];
        if ($filterPicId !== null) {
            abort_if($items === [], 404, 'Tidak ada item yang ditugaskan ke PIC ini.');
        }

        if ($httpRequest->query('format') === 'pdf') {
            $pdf = Pdf::loadView('print.rfq', $data)
                ->setPaper('A4', 'landscape')
                ->setWarnings(false);
            $safeNumber = preg_replace('/[^A-Za-z0-9._-]+/', '-', (string) $req->request_number);

            return $pdf->download("RFQ-{$safeNumber}-{$today}.pdf");
        }

        // Web view: render Vue component
        return Inertia::render('Print/RequestRfq', [
            'request' => $req,
            'rfqPic' => $rfqPic,
            'company' => $company,
            'items' => $items,
            'grouped' => $grouped,
            'summary' => [
                'total_value' => $totalValue,
                'total_items' => count($items),
                'vendor_count' => $uniqueVendors,
                'largest_item' => $largestItem,
            ],
            'today' => $today,
        ]);
    }

    /**
     * Data lampiran opsi harga untuk preview & cetak RFQ.
     * Gambar JPG/JPEG disematkan sebagai data URI agar ikut tercetak di PDF
     * (Dompdf tidak bisa membaca route ber-autentikasi). PDF/Excel hanya
     * ditampilkan sebagai nama + tautan unduh.
     */
    private function rfqAttachmentPayload(?Attachment $attachment, int $requestId, int $optionId): ?array
    {
        if (! $attachment) {
            return null;
        }

        $ext = strtolower((string) ($attachment->file_type ?: pathinfo($attachment->file_path, PATHINFO_EXTENSION)));
        $isImage = in_array($ext, ['jpg', 'jpeg'], true);
        $payload = [
            'name' => $attachment->original_name ?: $attachment->file_name,
            'extension' => $ext,
            'size' => (int) $attachment->size,
            'is_image' => $isImage,
            'data_uri' => null,
            'url' => route('requests.price-options.attachments.show', [$requestId, $optionId, $attachment->id]),
        ];

        // Batas 8 MB agar berkas base64 tidak membengkak di PDF.
        if ($isImage && (int) $attachment->size <= 8 * 1024 * 1024) {
            $path = $attachment->absolutePath();
            if ($path && is_file($path)) {
                $contents = @file_get_contents($path);
                if ($contents !== false) {
                    $payload['data_uri'] = 'data:'.($attachment->mime ?: 'image/jpeg').';base64,'.base64_encode($contents);
                }
            }
        }

        return $payload;
    }
}
