<?php

namespace App\Http\Controllers\Procurement;

use App\Http\Controllers\Controller;
use App\Models\CustomerPo;
use App\Models\Item;
use App\Models\VendorPr;
use App\Models\VendorPrItem;
use App\Services\DocumentNumberService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use App\Http\Controllers\Concerns\ClampsPerPage;

class VendorPrController extends Controller
{
    use ClampsPerPage;

    public function index(Request $request)
    {
        $query = VendorPr::with(['customerPo', 'requestedBy']);
        if ($request->filled('search')) {
            $s = $request->search;
            $query->where(fn($q) => $q->where('pr_number', 'like', "%{$s}%"));
        }
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }
        return Inertia::render('Procurement/VendorPrs/Index', [
            'items' => $query->orderBy('pr_date', 'desc')->paginate($this->perPage($request, 15))->withQueryString(),
            'filters' => $request->only(['search', 'status', 'per_page']),
        ]);
    }

    public function create()
    {
        return Inertia::render('Procurement/VendorPrs/Create', [
            'customerPos' => CustomerPo::where('status', 'active')->get(['id', 'po_number']),
            'items'       => Item::where('is_active', true)->get(['id', 'code', 'name', 'unit_id']),
        ]);
    }

    public function store(Request $request)
    {
        $v = $request->validate([
            'customer_po_id' => 'nullable|exists:customer_pos,id',
            'pr_date'        => 'required|date',
            'notes'          => 'nullable|string',
            'items'          => 'required|array|min:1',
            'items.*.item_id'   => 'required|exists:items,id',
            'items.*.quantity'  => 'required|numeric|min:0.01',
            'items.*.specs'     => 'nullable|string',
        ]);

        // numbering: PR-{year}-{seq} (simple)
        $year = now()->year;
        $seq = VendorPr::whereYear('pr_date', $year)->count() + 1;
        $number = sprintf('PR-%s-%04d', $year, $seq);

        return DB::transaction(function () use ($v, $number) {
            $pr = VendorPr::create([
                'pr_number'      => $number,
                'customer_po_id' => $v['customer_po_id'],
                'requested_by'   => Auth::id(),
                'pr_date'        => $v['pr_date'],
                'status'         => 'draft',
                'notes'          => $v['notes'] ?? null,
            ]);

            foreach ($v['items'] as $it) {
                VendorPrItem::create([
                    'vendor_pr_id' => $pr->id,
                    'item_id'      => $it['item_id'],
                    'quantity'     => $it['quantity'],
                    'specs'        => $it['specs'] ?? null,
                ]);
            }

            return redirect()->route('vendor-prs.index')->with('success', "PR Vendor {$number} dibuat.");
        });
    }

    public function show(VendorPr $vendorPr)
    {
        $vendorPr->load(['customerPo', 'requestedBy', 'items.item.unit']);
        return Inertia::render('Procurement/VendorPrs/Show', ['vendorPr' => $vendorPr]);
    }

    public function edit(VendorPr $vendorPr)
    {
        $vendorPr->load('items');
        return Inertia::render('Procurement/VendorPrs/Edit', [
            'vendorPr'    => $vendorPr,
            'customerPos' => CustomerPo::where('status', 'active')->get(['id', 'po_number']),
            'items'       => Item::where('is_active', true)->get(['id', 'code', 'name', 'unit_id']),
        ]);
    }

    public function update(Request $request, VendorPr $vendorPr)
    {
        $v = $request->validate([
            'customer_po_id' => 'nullable|exists:customer_pos,id',
            'pr_date'        => 'required|date',
            'notes'          => 'nullable|string',
            'items'          => 'required|array|min:1',
            'items.*.item_id'  => 'required|exists:items,id',
            'items.*.quantity' => 'required|numeric|min:0.01',
            'items.*.specs'    => 'nullable|string',
        ]);

        return DB::transaction(function () use ($v, $vendorPr) {
            $vendorPr->items()->delete();

            foreach ($v['items'] as $it) {
                VendorPrItem::create([
                    'vendor_pr_id' => $vendorPr->id,
                    'item_id'      => $it['item_id'],
                    'quantity'     => $it['quantity'],
                    'specs'        => $it['specs'] ?? null,
                ]);
            }

            $vendorPr->update([
                'customer_po_id' => $v['customer_po_id'] ?? null,
                'pr_date'        => $v['pr_date'],
                'notes'          => $v['notes'] ?? null,
            ]);

            return redirect()->route('vendor-prs.index')->with('success', 'PR Vendor diperbarui.');
        });
    }

    public function destroy(VendorPr $vendorPr)
    {
        $vendorPr->delete();
        return redirect()->route('vendor-prs.index')->with('success', 'PR Vendor dihapus.');
    }
}
