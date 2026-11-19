<?php

namespace App\Http\Controllers;

use App\Models\CustomerInvoice;
use App\Models\CustomerPo;
use App\Models\DeliveryOrder;
use App\Models\GoodsReceipt;
use App\Models\Quotation;
use App\Models\Request as RequestModel;
use App\Models\TukarFaktur;
use App\Models\VendorInvoice;
use App\Models\VendorPo;
use App\Models\VendorPr;
use App\Models\VendorQuotation;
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
            'company' => $req->company ?? \App\Models\Company::where('is_active', true)->orderBy('id')->first(),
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
            : ('Q-' . $req->request_number);

        // Kop surat mengikuti perusahaan (PT/CV) yang dipilih saat review.
        $company = $req->company ?? \App\Models\Company::where('is_active', true)->orderBy('id')->first();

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

            $remarkText = collect($item->remarks)
                ->filter(fn ($r) => in_array((int) $r->column_id, $printRemarkColumnIds, true))
                ->filter(fn ($r) => (bool) $r->print_on_quotation)
                ->map(fn ($r) => trim((string) $r->value))
                ->filter(fn ($v) => $v !== '')
                ->implode(' | ');

            $items[] = [
                'quantity'    => $qty,
                'unit_price'  => round($dpp, 2),
                'total_price' => round($dpp * $qty, 2),
                'remark'      => $remarkText,
                'item'        => [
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
            'quotation_date'   => optional($req->updated_at)->toDateString(),
            'status'           => 'approved',
            'notes'            => $req->notes,
            'remark_label'     => $printRemarkColumns->first()->label ?? null,
            'company'          => $company,
            'request'          => [
                'request_number' => $req->request_number,
                'customer'       => $req->customer,
                'vessel'         => $req->vessel,
                'ordered_by'     => $req->ordered_by,
            ],
            'currentRevision'  => [[
                'revision_number' => 1,
                'pic'             => $req->pic,
                'company'         => $company,
                'items'           => $items,
                'total'           => $total,
            ]],
        ];

        return Inertia::render('Print/Quotation', [
            'quotation' => $payload,
            'totals'    => [
                'subtotal'  => $subtotal,
                'taxRate'   => $effectiveRate,
                'taxAmount' => $taxAmount,
                'total'     => $total,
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
}