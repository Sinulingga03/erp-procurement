<?php

namespace App\Http\Controllers\Procurement;

use App\Http\Controllers\Controller;
use App\Models\Item;
use App\Models\Vendor;
use App\Models\VendorPr;
use App\Models\VendorQuotation;
use App\Models\VendorQuotationItem;
use App\Models\VendorQuotationRevision;
use App\Services\DocumentNumberService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use App\Http\Controllers\Concerns\ClampsPerPage;

class VendorQuotationController extends Controller
{
    use ClampsPerPage;

    public function index(Request $request)
    {
        $query = VendorQuotation::with(['vendor', 'vendorPr']);
        if ($request->filled('search')) {
            $s = $request->search;
            $query->where(fn($q) => $q->where('quotation_number', 'like', "%{$s}%"));
        }
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }
        return Inertia::render('Procurement/VendorQuotations/Index', [
            'items' => $query->orderBy('quotation_date', 'desc')->paginate($this->perPage($request, 15))->withQueryString(),
            'filters' => $request->only(['search', 'status', 'per_page']),
        ]);
    }

    public function create()
    {
        return Inertia::render('Procurement/VendorQuotations/Create', [
            'vendors'   => Vendor::where('is_active', true)->get(['id', 'name', 'code']),
            'vendorPrs' => VendorPr::where('status', 'approved')->get(['id', 'pr_number']),
            'items'     => Item::where('is_active', true)->get(['id', 'code', 'name', 'unit_id']),
        ]);
    }

    public function store(Request $request)
    {
        $v = $request->validate([
            'vendor_id'       => 'required|exists:vendors,id',
            'vendor_pr_id'    => 'nullable|exists:vendor_prs,id',
            'quotation_number'=> 'nullable|string|unique:vendor_quotations,quotation_number',
            'quotation_date'  => 'required|date',
            'items'           => 'required|array|min:1',
            'items.*.item_id'   => 'required|exists:items,id',
            'items.*.quantity'  => 'required|numeric|min:0.01',
            'items.*.unit_price'=> 'required|numeric|min:0',
        ]);

        return DB::transaction(function () use ($v) {
            $vendor = Vendor::findOrFail($v['vendor_id']);
            $docService = app(DocumentNumberService::class);
            $company = $vendor->company ?? null;

            if (empty($v['quotation_number'])) {
                $number = $company ? $docService->generate($company, 'vendor_quotation') : sprintf('VQ-%s-%04d', now()->year, VendorQuotation::whereYear('quotation_date', now()->year)->count() + 1);
            } else {
                $number = $v['quotation_number'];
            }

            $vq = VendorQuotation::create([
                'quotation_number' => $number,
                'vendor_id'        => $v['vendor_id'],
                'vendor_pr_id'     => $v['vendor_pr_id'],
                'quotation_date'   => $v['quotation_date'],
                'status'           => 'received',
                'current_revision' => 1,
            ]);

            // Revision 1
            $total = 0;
            $rev = VendorQuotationRevision::create([
                'vendor_quotation_id' => $vq->id,
                'revision_number'     => 1,
                'revision_date'       => $v['quotation_date'],
                'total_amount'        => 0, // will update after items
                'revision_reason'     => 'Initial revision',
            ]);

            foreach ($v['items'] as $it) {
                $tp = $it['quantity'] * $it['unit_price'];
                $total += $tp;
                VendorQuotationItem::create([
                    'vendor_quotation_revision_id' => $rev->id,
                    'item_id'                      => $it['item_id'],
                    'quantity'                     => $it['quantity'],
                    'unit_price'                   => $it['unit_price'],
                    'total_price'                  => $tp,
                ]);
            }

            $rev->update(['total_amount' => $total]);

            return redirect()->route('vendor-quotations.index')->with('success', "Quotation Vendor {$number} dibuat.");
        });
    }

    public function show(VendorQuotation $vendorQuotation)
    {
        $vendorQuotation->load(['vendor', 'vendorPr', 'currentRevision.items.item.unit']);
        return Inertia::render('Procurement/VendorQuotations/Show', ['vendorQuotation' => $vendorQuotation]);
    }

    public function edit(VendorQuotation $vendorQuotation)
    {
        $vendorQuotation->load('currentRevision.items');
        return Inertia::render('Procurement/VendorQuotations/Edit', [
            'vendorQuotation' => $vendorQuotation,
            'vendors'         => Vendor::where('is_active', true)->get(['id', 'name', 'code']),
            'vendorPrs'       => VendorPr::where('status', 'approved')->get(['id', 'pr_number']),
            'items'           => Item::where('is_active', true)->get(['id', 'code', 'name', 'unit_id']),
        ]);
    }

    public function update(Request $request, VendorQuotation $vendorQuotation)
    {
        $v = $request->validate([
            'vendor_id'       => 'required|exists:vendors,id',
            'vendor_pr_id'    => 'nullable|exists:vendor_prs,id',
            'quotation_date'  => 'required|date',
            'items'           => 'required|array|min:1',
            'items.*.item_id'   => 'required|exists:items,id',
            'items.*.quantity'  => 'required|numeric|min:0.01',
            'items.*.unit_price'=> 'required|numeric|min:0',
        ]);

        return DB::transaction(function () use ($v, $vendorQuotation) {
            $nextRev = $vendorQuotation->current_revision + 1;
            $total = 0;

            $rev = VendorQuotationRevision::create([
                'vendor_quotation_id' => $vendorQuotation->id,
                'revision_number'     => $nextRev,
                'revision_date'       => $v['quotation_date'],
                'total_amount'        => 0,
                'revision_reason'     => 'Revision update',
            ]);

            foreach ($v['items'] as $it) {
                $tp = $it['quantity'] * $it['unit_price'];
                $total += $tp;
                VendorQuotationItem::create([
                    'vendor_quotation_revision_id' => $rev->id,
                    'item_id'                      => $it['item_id'],
                    'quantity'                     => $it['quantity'],
                    'unit_price'                   => $it['unit_price'],
                    'total_price'                  => $tp,
                ]);
            }

            $rev->update(['total_amount' => $total]);

            $vendorQuotation->update([
                'vendor_id'        => $v['vendor_id'],
                'vendor_pr_id'     => $v['vendor_pr_id'],
                'quotation_date'   => $v['quotation_date'],
                'current_revision' => $nextRev,
            ]);

            return redirect()->route('vendor-quotations.index')->with('success', 'Quotation Vendor diperbarui (revisi baru).');
        });
    }

    public function destroy(VendorQuotation $vendorQuotation)
    {
        $vendorQuotation->delete();
        return redirect()->route('vendor-quotations.index')->with('success', 'Quotation Vendor dihapus.');
    }
}
