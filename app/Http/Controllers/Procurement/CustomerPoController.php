<?php

namespace App\Http\Controllers\Procurement;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Customer;
use App\Models\CustomerPo;
use App\Models\CustomerPoItem;
use App\Models\Item;
use App\Models\Quotation;
use App\Models\Vessel;
use App\Services\DocumentNumberService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use App\Http\Controllers\Concerns\ClampsPerPage;

class CustomerPoController extends Controller
{
    use ClampsPerPage;

    public function index(Request $request)
    {
        $query = CustomerPo::with(['customer', 'vessel', 'quotation']);
        if ($request->filled('search')) {
            $s = $request->search;
            $query->where(fn($q) => $q->where('po_number', 'like', "%{$s}%"));
        }
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }
        return Inertia::render('Procurement/CustomerPos/Index', [
            'items' => $query->orderBy('po_date', 'desc')->paginate($this->perPage($request, 15))->withQueryString(),
            'filters' => $request->only(['search', 'status', 'per_page']),
        ]);
    }

    public function create()
    {
        return Inertia::render('Procurement/CustomerPos/Create', [
            'companies'   => Company::where('is_active', true)->get(['id', 'name', 'code']),
            'customers'   => Customer::where('is_active', true)->get(['id', 'name', 'code']),
            'vessels'     => Vessel::where('is_active', true)->get(['id', 'name', 'code', 'customer_id']),
            'quotations'  => Quotation::where('status', 'approved')->with('company')->get(['id', 'quotation_number', 'company_id']),
            'items'       => Item::where('is_active', true)->get(['id', 'code', 'name', 'unit_id']),
        ]);
    }

    public function store(Request $request)
    {
        $v = $request->validate([
            'customer_id'          => 'required|exists:customers,id',
            'vessel_id'            => 'nullable|exists:vessels,id',
            'quotation_id'         => 'nullable|exists:quotations,id',
            'po_number'            => 'nullable|string|unique:customer_pos,po_number',
            'po_date'              => 'required|date',
            'delivery_due_date'    => 'nullable|date',
            'notes'                => 'nullable|string',
            'items'                => 'required|array|min:1',
            'items.*.item_id'      => 'required|exists:items,id',
            'items.*.quantity'     => 'required|numeric|min:0.01',
            'items.*.unit_price'   => 'required|numeric|min:0',
        ]);

        return DB::transaction(function () use ($v) {
            // Numbering: manual (customer's own PO number) or auto fallback
            $poNumber = $v['po_number'] ?? null;
            if (empty($poNumber)) {
                $year = now()->year;
                $seq = CustomerPo::whereYear('po_date', $year)->count() + 1;
                $poNumber = sprintf('CPO-%s-%04d', $year, $seq);
            }

            // Compute total from items
            $total = 0;
            foreach ($v['items'] as $it) {
                $total += $it['quantity'] * $it['unit_price'];
            }

            $po = CustomerPo::create([
                'po_number'           => $poNumber,
                'customer_id'         => $v['customer_id'],
                'vessel_id'           => $v['vessel_id'],
                'quotation_id'        => $v['quotation_id'],
                'po_date'             => $v['po_date'],
                'delivery_due_date'   => $v['delivery_due_date'],
                'total_amount'        => $total,
                'status'              => 'draft',
                'notes'               => $v['notes'] ?? null,
            ]);

            foreach ($v['items'] as $it) {
                CustomerPoItem::create([
                    'customer_po_id'    => $po->id,
                    'item_id'           => $it['item_id'],
                    'quantity'          => $it['quantity'],
                    'unit_price'        => $it['unit_price'],
                    'total_price'       => $it['quantity'] * $it['unit_price'],
                    'delivered_quantity'=> 0,
                ]);
            }

            return redirect()->route('customer-pos.index')->with('success', "PO Customer {$poNumber} dibuat.");
        });
    }

    public function show(CustomerPo $customerPo)
    {
        $customerPo->load(['customer', 'vessel', 'quotation', 'items.item.unit']);
        return Inertia::render('Procurement/CustomerPos/Show', ['customerPo' => $customerPo]);
    }

    public function edit(CustomerPo $customerPo)
        {
            $customerPo->load('items');
            return Inertia::render('Procurement/CustomerPos/Edit', [
                'customerPo'  => $customerPo,
                'customers'   => Customer::where('is_active', true)->get(['id', 'name', 'code']),
                'vessels'     => Vessel::where('is_active', true)->get(['id', 'name', 'code', 'customer_id']),
                'quotations'  => Quotation::where('status', 'approved')->with('company')->get(['id', 'quotation_number', 'company_id']),
                'items'       => Item::where('is_active', true)->get(['id', 'code', 'name', 'unit_id']),
            ]);
        }

        public function update(Request $request, CustomerPo $customerPo)
        {
            $v = $request->validate([
                'po_date'           => 'required|date',
                'delivery_due_date' => 'nullable|date',
                'notes'             => 'nullable|string',
                'items'             => 'required|array|min:1',
                'items.*.item_id'   => 'required|exists:items,id',
                'items.*.quantity'  => 'required|numeric|min:0.01',
                'items.*.unit_price'=> 'required|numeric|min:0',
            ]);

            return DB::transaction(function () use ($v, $customerPo) {
                $total = 0;
                foreach ($v['items'] as $it) {
                    $total += $it['quantity'] * $it['unit_price'];
                }

                $customerPo->items()->delete();

                foreach ($v['items'] as $it) {
                    CustomerPoItem::create([
                        'customer_po_id'    => $customerPo->id,
                        'item_id'           => $it['item_id'],
                        'quantity'          => $it['quantity'],
                        'unit_price'        => $it['unit_price'],
                        'total_price'       => $it['quantity'] * $it['unit_price'],
                        'delivered_quantity'=> 0,
                    ]);
                }

                $customerPo->update([
                    'po_date'           => $v['po_date'],
                    'delivery_due_date' => $v['delivery_due_date'],
                    'total_amount'      => $total,
                    'notes'             => $v['notes'] ?? null,
                ]);

                return redirect()->route('customer-pos.index')->with('success', 'PO Customer diperbarui.');
            });
        }

    public function destroy(CustomerPo $customerPo)
    {
        $customerPo->delete();
        return redirect()->route('customer-pos.index')->with('success', 'PO Customer dihapus.');
    }
}
