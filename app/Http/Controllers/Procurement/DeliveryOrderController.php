<?php

namespace App\Http\Controllers\Procurement;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Customer;
use App\Models\CustomerPo;
use App\Models\DeliveryOrder;
use App\Models\DeliveryOrderItem;
use App\Models\Item;
use App\Models\Vessel;
use App\Services\DocumentNumberService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use App\Http\Controllers\Concerns\ClampsPerPage;

class DeliveryOrderController extends Controller
{
    use ClampsPerPage;

    public function index(Request $request)
    {
        $query = DeliveryOrder::with(['customer', 'vessel', 'company', 'customerPo']);
        if ($request->filled('search')) {
            $s = $request->search;
            $query->where(fn($q) => $q->where('do_number', 'like', "%{$s}%"));
        }
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }
        return Inertia::render('Procurement/DeliveryOrders/Index', [
            'items' => $query->orderBy('do_date', 'desc')->paginate($this->perPage($request, 15))->withQueryString(),
            'filters' => $request->only(['search', 'status', 'per_page']),
        ]);
    }

    public function create()
    {
        return Inertia::render('Procurement/DeliveryOrders/Create', [
            'companies'   => Company::where('is_active', true)->get(['id', 'name', 'code']),
            'customers'   => Customer::where('is_active', true)->get(['id', 'name', 'code']),
            'vessels'     => Vessel::where('is_active', true)->get(['id', 'name', 'code', 'customer_id']),
            'customerPos' => CustomerPo::where('status', 'active')->get(['id', 'po_number']),
            'items'       => Item::where('is_active', true)->get(['id', 'code', 'name', 'unit_id']),
        ]);
    }

    public function store(Request $request)
    {
        $v = $request->validate([
            'company_id'                => 'required|exists:companies,id',
            'customer_id'               => 'required|exists:customers,id',
            'vessel_id'                 => 'nullable|exists:vessels,id',
            'customer_po_id'            => 'nullable|exists:customer_pos,id',
            'delivery_destination_type' => 'required|in:vessel,warehouse,other',
            'do_date'                   => 'required|date',
            'driver_name'               => 'nullable|string',
            'driver_phone'              => 'nullable|string',
            'prepared_by_name'          => 'nullable|string',
            'notes'                     => 'nullable|string',
            'items'                     => 'required|array|min:1',
            'items.*.item_id'           => 'required|exists:items,id',
            'items.*.quantity'          => 'required|numeric|min:0.01',
            'items.*.notes'             => 'nullable|string',
        ]);

        $company = Company::findOrFail($v['company_id']);

        return DB::transaction(function () use ($v, $company) {
            $docService = app(DocumentNumberService::class);
            $number = $docService->generate($company, 'delivery_order');

            $do = DeliveryOrder::create([
                'do_number'                 => $number,
                'company_id'                => $v['company_id'],
                'customer_id'               => $v['customer_id'],
                'vessel_id'                 => ($v['vessel_id'] ?? null),
                'customer_po_id'            => ($v['customer_po_id'] ?? null),
                'delivery_destination_type' => ($v['delivery_destination_type'] ?? null),
                'do_date'                   => $v['do_date'],
                'driver_name'               => ($v['driver_name'] ?? null),
                'driver_phone'              => ($v['driver_phone'] ?? null),
                'prepared_by_name'          => ($v['prepared_by_name'] ?? null),
                'status'                    => 'draft',
                'notes'                     => $v['notes'] ?? null,
            ]);

            foreach ($v['items'] as $it) {
                DeliveryOrderItem::create([
                    'delivery_order_id' => $do->id,
                    'item_id'           => $it['item_id'],
                    'quantity'          => $it['quantity'],
                    'notes'             => $it['notes'] ?? null,
                ]);
            }

            return redirect()->route('delivery-orders.index')->with('success', "Delivery Order {$number} dibuat.");
        });
    }

    public function show(DeliveryOrder $deliveryOrder)
    {
        $deliveryOrder->load(['customer', 'vessel', 'company', 'customerPo', 'items.item.unit']);
        return Inertia::render('Procurement/DeliveryOrders/Show', ['deliveryOrder' => $deliveryOrder]);
    }

    public function edit(DeliveryOrder $deliveryOrder)
    {
        $deliveryOrder->load('items');
        return Inertia::render('Procurement/DeliveryOrders/Edit', [
            'deliveryOrder' => $deliveryOrder,
            'companies'     => Company::where('is_active', true)->get(['id', 'name', 'code']),
            'customers'     => Customer::where('is_active', true)->get(['id', 'name', 'code']),
            'vessels'       => Vessel::where('is_active', true)->get(['id', 'name', 'code', 'customer_id']),
            'customerPos'   => CustomerPo::where('status', 'active')->get(['id', 'po_number']),
            'items'         => Item::where('is_active', true)->get(['id', 'code', 'name', 'unit_id']),
        ]);
    }

    public function update(Request $request, DeliveryOrder $deliveryOrder)
    {
        $v = $request->validate([
            'do_date'                   => 'required|date',
            'driver_name'               => 'nullable|string',
            'driver_phone'              => 'nullable|string',
            'prepared_by_name'          => 'nullable|string',
            'delivery_destination_type' => 'required|in:vessel,warehouse,other',
            'notes'                     => 'nullable|string',
            'items'                     => 'required|array|min:1',
            'items.*.item_id'           => 'required|exists:items,id',
            'items.*.quantity'          => 'required|numeric|min:0.01',
            'items.*.notes'             => 'nullable|string',
        ]);

        return DB::transaction(function () use ($v, $deliveryOrder) {
            $deliveryOrder->items()->delete();

            foreach ($v['items'] as $it) {
                DeliveryOrderItem::create([
                    'delivery_order_id' => $deliveryOrder->id,
                    'item_id'           => $it['item_id'],
                    'quantity'          => $it['quantity'],
                    'notes'             => $it['notes'] ?? null,
                ]);
            }

            $deliveryOrder->update([
                'do_date'                   => $v['do_date'],
                'driver_name'               => ($v['driver_name'] ?? null),
                'driver_phone'              => ($v['driver_phone'] ?? null),
                'prepared_by_name'          => ($v['prepared_by_name'] ?? null),
                'delivery_destination_type' => ($v['delivery_destination_type'] ?? null),
                'notes'                     => $v['notes'] ?? null,
            ]);

            return redirect()->route('delivery-orders.index')->with('success', 'DO diperbarui.');
        });
    }

    public function destroy(DeliveryOrder $deliveryOrder)
    {
        $deliveryOrder->delete();
        return redirect()->route('delivery-orders.index')->with('success', 'DO dihapus.');
    }
}
