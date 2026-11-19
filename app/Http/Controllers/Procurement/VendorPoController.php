<?php

namespace App\Http\Controllers\Procurement;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\CustomerPo;
use App\Models\Item;
use App\Models\Vendor;
use App\Models\VendorPo;
use App\Models\VendorPoItem;
use App\Models\VendorQuotation;
use App\Services\DocumentNumberService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use App\Http\Controllers\Concerns\ClampsPerPage;

class VendorPoController extends Controller
{
    use ClampsPerPage;

    public function index(Request $request)
    {
        $query = VendorPo::with(['company', 'vendor', 'vendorQuotation', 'customerPo']);
        if ($request->filled('search')) {
            $s = $request->search;
            $query->where(fn($q) => $q->where('po_number', 'like', "%{$s}%"));
        }
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }
        return Inertia::render('Procurement/VendorPos/Index', [
            'items' => $query->orderBy('po_date', 'desc')->paginate($this->perPage($request, 15))->withQueryString(),
            'filters' => $request->only(['search', 'status', 'per_page']),
        ]);
    }

    public function create()
    {
        return Inertia::render('Procurement/VendorPos/Create', [
            'companies'          => Company::where('is_active', true)->get(['id', 'name', 'code']),
            'vendors'            => Vendor::where('is_active', true)->get(['id', 'name', 'code']),
            'vendorQuotations'   => VendorQuotation::where('status', 'accepted')->with('vendor')->get(['id', 'quotation_number', 'vendor_id']),
            'customerPos'        => CustomerPo::where('status', 'active')->get(['id', 'po_number']),
            'items'              => Item::where('is_active', true)->get(['id', 'code', 'name', 'unit_id']),
        ]);
    }

    public function store(Request $request)
    {
        $v = $request->validate([
            'company_id'           => 'required|exists:companies,id',
            'vendor_id'            => 'required|exists:vendors,id',
            'vendor_quotation_id'  => 'nullable|exists:vendor_quotations,id',
            'customer_po_id'       => 'nullable|exists:customer_pos,id',
            'po_date'              => 'required|date',
            'top_days'             => 'required|integer|min:0',
            'notes'                => 'nullable|string',
            'items'                => 'required|array|min:1',
            'items.*.item_id'      => 'required|exists:items,id',
            'items.*.quantity'     => 'required|numeric|min:0.01',
            'items.*.unit_price'   => 'required|numeric|min:0',
        ]);

        $company = Company::findOrFail($v['company_id']);

        return DB::transaction(function () use ($v, $company) {
            $docService = app(DocumentNumberService::class);
            $number = $docService->generate($company, 'vendor_po');

            $total = 0;
            foreach ($v['items'] as $it) {
                $total += $it['quantity'] * $it['unit_price'];
            }

            $due = now()->parse($v['po_date'])->addDays($v['top_days']);

            $po = VendorPo::create([
                'po_number'            => $number,
                'company_id'           => $v['company_id'],
                'vendor_id'            => $v['vendor_id'],
                'vendor_quotation_id'  => $v['vendor_quotation_id'],
                'customer_po_id'       => $v['customer_po_id'],
                'po_date'              => $v['po_date'],
                'top_days'             => $v['top_days'],
                'due_date'             => $due->toDateString(),
                'total_amount'         => $total,
                'status'               => 'draft',
                'notes'                => $v['notes'] ?? null,
            ]);

            foreach ($v['items'] as $it) {
                VendorPoItem::create([
                    'vendor_po_id'       => $po->id,
                    'item_id'            => $it['item_id'],
                    'quantity'           => $it['quantity'],
                    'unit_price'         => $it['unit_price'],
                    'total_price'        => $it['quantity'] * $it['unit_price'],
                    'received_quantity'  => 0,
                ]);
            }

            return redirect()->route('vendor-pos.index')->with('success', "PO Vendor {$number} dibuat.");
        });
    }

    public function show(VendorPo $vendorPo)
    {
        $vendorPo->load(['company', 'vendor', 'vendorQuotation', 'customerPo', 'items.item.unit']);
        return Inertia::render('Procurement/VendorPos/Show', ['vendorPo' => $vendorPo]);
    }

    public function edit(VendorPo $vendorPo)
    {
        $vendorPo->load('items');
        return Inertia::render('Procurement/VendorPos/Edit', [
            'vendorPo'           => $vendorPo,
            'companies'          => Company::where('is_active', true)->get(['id', 'name', 'code']),
            'vendors'            => Vendor::where('is_active', true)->get(['id', 'name', 'code']),
            'vendorQuotations'   => VendorQuotation::where('status', 'accepted')->with('vendor')->get(['id', 'quotation_number', 'vendor_id']),
            'customerPos'        => CustomerPo::where('status', 'active')->get(['id', 'po_number']),
            'items'              => Item::where('is_active', true)->get(['id', 'code', 'name', 'unit_id']),
        ]);
    }

    public function update(Request $request, VendorPo $vendorPo)
    {
        $v = $request->validate([
            'po_date'           => 'required|date',
            'top_days'          => 'required|integer|min:0',
            'notes'             => 'nullable|string',
            'items'             => 'required|array|min:1',
            'items.*.item_id'   => 'required|exists:items,id',
            'items.*.quantity'  => 'required|numeric|min:0.01',
            'items.*.unit_price'=> 'required|numeric|min:0',
        ]);

        return DB::transaction(function () use ($v, $vendorPo) {
            $total = 0;
            foreach ($v['items'] as $it) {
                $total += $it['quantity'] * $it['unit_price'];
            }
            $due = now()->parse($v['po_date'])->addDays($v['top_days']);

            $newItemIds = [];

            foreach ($v['items'] as $index => $it) {
                $existingItem = $vendorPo->items()->skip($index)->first();
                $totalPrice = $it['quantity'] * $it['unit_price'];

                if ($existingItem) {
                    $existingItem->update([
                        'item_id'       => $it['item_id'],
                        'quantity'      => $it['quantity'],
                        'unit_price'    => $it['unit_price'],
                        'total_price'   => $totalPrice,
                    ]);
                    $newItemIds[] = $existingItem->id;
                } else {
                    $created = VendorPoItem::create([
                        'vendor_po_id'      => $vendorPo->id,
                        'item_id'           => $it['item_id'],
                        'quantity'          => $it['quantity'],
                        'unit_price'        => $it['unit_price'],
                        'total_price'       => $totalPrice,
                        'received_quantity' => 0,
                    ]);
                    $newItemIds[] = $created->id;
                }
            }

            // Delete extra items that are not in new list, only if they have no goods receipts
            $itemsToKeep = $newItemIds;
            $vendorPo->items()->whereNotIn('id', $itemsToKeep)->each(function ($item) {
                if ($item->goodsReceiptItems()->count() === 0) {
                    $item->delete();
                }
            });

            $vendorPo->update([
                'po_date'      => $v['po_date'],
                'top_days'     => $v['top_days'],
                'due_date'     => $due->toDateString(),
                'total_amount' => $total,
                'notes'        => $v['notes'] ?? null,
            ]);

            return redirect()->route('vendor-pos.index')->with('success', 'PO Vendor diperbarui.');
        });
    }

    public function destroy(VendorPo $vendorPo)
    {
        $vendorPo->delete();
        return redirect()->route('vendor-pos.index')->with('success', 'PO Vendor dihapus.');
    }
}
