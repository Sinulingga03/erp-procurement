<?php

namespace App\Http\Controllers\Procurement;

use App\Http\Controllers\Controller;
use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptItem;
use App\Models\Item;
use App\Models\VendorPo;
use App\Models\VendorPoItem;
use App\Services\DocumentNumberService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use App\Http\Controllers\Concerns\ClampsPerPage;

class GoodsReceiptController extends Controller
{
    use ClampsPerPage;

    public function index(Request $request)
    {
        $query = GoodsReceipt::with(['vendorPo.vendor', 'receivedBy']);
        if ($request->filled('search')) {
            $s = $request->search;
            $query->where(fn($q) => $q->where('receipt_number', 'like', "%{$s}%"));
        }
        return Inertia::render('Procurement/GoodsReceipts/Index', [
            'items' => $query->orderBy('receipt_date', 'desc')->paginate($this->perPage($request, 15))->withQueryString(),
            'filters' => $request->only(['search', 'status', 'per_page']),
        ]);
    }

    public function create()
    {
        return Inertia::render('Procurement/GoodsReceipts/Create', [
            'vendorPos' => VendorPo::whereIn('status', ['confirmed', 'partially_received'])->with('vendor')->get(['id', 'po_number', 'vendor_id']),
            'items'     => Item::where('is_active', true)->get(['id', 'code', 'name', 'unit_id']),
        ]);
    }

    public function store(Request $request)
    {
        $v = $request->validate([
            'vendor_po_id'                => 'required|exists:vendor_pos,id',
            'receipt_date'                => 'required|date',
            'vendor_delivery_note_number' => 'nullable|string',
            'notes'                       => 'nullable|string',
            'items'                       => 'required|array|min:1',
            'items.*.item_id'             => 'required|exists:items,id',
            'items.*.quantity_received'   => 'required|numeric|min:0.01',
            'items.*.condition'           => 'required|in:good,damaged,partial',
            'items.*.notes'               => 'nullable|string',
        ]);

        $vendorPo = VendorPo::with('items')->findOrFail($v['vendor_po_id']);

        return DB::transaction(function () use ($v, $vendorPo) {
            $company = $vendorPo->company;
            $docService = app(DocumentNumberService::class);
            $number = $docService->generate($company, 'goods_receipt');

            $gr = GoodsReceipt::create([
                'receipt_number'              => $number,
                'vendor_po_id'                => $v['vendor_po_id'],
                'receipt_date'                => $v['receipt_date'],
                'vendor_delivery_note_number' => $v['vendor_delivery_note_number'],
                'received_by'                 => Auth::id(),
                'notes'                       => $v['notes'] ?? null,
            ]);

            // Build lookup: item_id -> vendor_po_item_id (take first match)
            $vpiLookup = $vendorPo->items->keyBy('item_id');

            foreach ($v['items'] as $it) {
                $vpoItem = $vpiLookup->get($it['item_id']);
                if (!$vpoItem) {
                    // Find any vendor_po_item for this vendor_po and item (fallback)
                    $vpoItem = VendorPoItem::where('vendor_po_id', $vendorPo->id)
                        ->where('item_id', $it['item_id'])
                        ->first();
                }
                // vendor_po_item_id is NOT NULL in DB, must have a value
                $vpiId = $vpoItem?->id ?? $vendorPo->items->first()?->id;

                GoodsReceiptItem::create([
                    'goods_receipt_id'      => $gr->id,
                    'vendor_po_item_id'     => $vpiId,
                    'item_id'               => $it['item_id'],
                    'quantity_received'     => $it['quantity_received'],
                    'condition'             => $it['condition'],
                    'notes'                 => $it['notes'] ?? null,
                ]);
            }

            // Update vendor PO status
            $totalReceived = $vendorPo->items->sum(function ($vpi) use ($gr) {
                return $gr->items->where('item_id', $vpi->item_id)->sum('quantity_received');
            });
            $totalOrdered = $vendorPo->items->sum('quantity');
            if ($totalReceived >= $totalOrdered) {
                $vendorPo->status = 'fully_received';
            } elseif ($totalReceived > 0) {
                $vendorPo->status = 'partially_received';
            }
            $vendorPo->save();

            return redirect()->route('goods-receipts.index')->with('success', "Penerimaan {$number} dicatat.");
        });
    }

    public function show(GoodsReceipt $goodsReceipt)
    {
        $goodsReceipt->load(['vendorPo.vendor', 'receivedBy', 'items.item.unit']);
        return Inertia::render('Procurement/GoodsReceipts/Show', ['goodsReceipt' => $goodsReceipt]);
    }

    public function edit(GoodsReceipt $goodsReceipt)
    {
        $goodsReceipt->load(['vendorPo.items.item']);
        return Inertia::render('Procurement/GoodsReceipts/Edit', [
            'goodsReceipt' => $goodsReceipt,
            'vendorPos'    => VendorPo::whereIn('status', ['confirmed', 'partially_received'])->with('vendor')->get(['id', 'po_number']),
            'items'        => Item::where('is_active', true)->get(['id', 'code', 'name', 'unit_id']),
        ]);
    }

    public function update(Request $request, GoodsReceipt $goodsReceipt)
    {
        $v = $request->validate([
            'receipt_date'                => 'required|date',
            'vendor_delivery_note_number' => 'nullable|string',
            'notes'                       => 'nullable|string',
            'items'                       => 'required|array|min:1',
            'items.*.item_id'             => 'required|exists:items,id',
            'items.*.quantity_received'   => 'required|numeric|min:0.01',
            'items.*.condition'           => 'required|in:good,damaged,partial',
            'items.*.notes'               => 'nullable|string',
        ]);

        return DB::transaction(function () use ($v, $goodsReceipt) {
            $vendorPo = $goodsReceipt->vendorPo;
            $vpiLookup = $vendorPo->items->keyBy('item_id');

            $goodsReceipt->items()->delete();

            foreach ($v['items'] as $it) {
                $vpoItem = $vpiLookup->get($it['item_id']);
                if (!$vpoItem) {
                    $vpoItem = VendorPoItem::where('vendor_po_id', $vendorPo->id)
                        ->where('item_id', $it['item_id'])
                        ->first();
                }
                $vpiId = $vpoItem?->id ?? $vendorPo->items->first()?->id;

                GoodsReceiptItem::create([
                    'goods_receipt_id'  => $goodsReceipt->id,
                    'vendor_po_item_id' => $vpiId,
                    'item_id'           => $it['item_id'],
                    'quantity_received' => $it['quantity_received'],
                    'condition'         => $it['condition'],
                    'notes'             => $it['notes'] ?? null,
                ]);
            }

            $goodsReceipt->update([
                'receipt_date'                => $v['receipt_date'],
                'vendor_delivery_note_number' => $v['vendor_delivery_note_number'],
                'notes'                       => $v['notes'] ?? null,
            ]);

            // Recalc vendor PO status
            $totalReceived = $vendorPo->items->sum(function ($vpi) use ($goodsReceipt) {
                return $goodsReceipt->items->where('item_id', $vpi->item_id)->sum('quantity_received');
            });
            $totalOrdered = $vendorPo->items->sum('quantity');
            if ($totalReceived >= $totalOrdered) {
                $vendorPo->status = 'fully_received';
            } elseif ($totalReceived > 0) {
                $vendorPo->status = 'partially_received';
            }
            $vendorPo->save();

            return redirect()->route('goods-receipts.index')->with('success', 'Penerimaan diperbarui.');
        });
    }

    public function destroy(GoodsReceipt $goodsReceipt)
    {
        $goodsReceipt->delete();
        return redirect()->route('goods-receipts.index')->with('success', 'Penerimaan dihapus.');
    }
}
