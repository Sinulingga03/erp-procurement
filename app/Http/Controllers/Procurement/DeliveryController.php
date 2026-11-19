<?php

namespace App\Http\Controllers\Procurement;

use App\Http\Controllers\Controller;
use App\Models\Delivery;
use App\Models\DeliveryOrder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use App\Http\Controllers\Concerns\ClampsPerPage;

class DeliveryController extends Controller
{
    use ClampsPerPage;

    public function index(Request $request)
    {
        $query = Delivery::with('deliveryOrder.customer');
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }
        return Inertia::render('Procurement/Deliveries/Index', [
            'items' => $query->orderBy('id', 'desc')->paginate($this->perPage($request, 15))->withQueryString(),
            'filters' => $request->only(['status', 'per_page']),
        ]);
    }

    public function create()
    {
        return Inertia::render('Procurement/Deliveries/Create', [
            'deliveryOrders' => DeliveryOrder::where('status', 'printed')->get(['id', 'do_number']),
            'statuses'       => ['pending', 'in_transit', 'delivered', 'failed'],
        ]);
    }

    public function store(Request $request)
    {
        $v = $request->validate([
            'delivery_order_id' => 'required|exists:delivery_orders,id',
            'departed_at'       => 'nullable|date',
            'arrived_at'        => 'nullable|date',
            'status'            => 'required|in:pending,in_transit,delivered,failed',
            'handover_notes'    => 'nullable|string',
        ]);

        Delivery::create($v);
        return redirect()->route('deliveries.index')->with('success', 'Pengantaran dicatat.');
    }

    public function show(Delivery $delivery)
    {
        $delivery->load('deliveryOrder.customer');
        return Inertia::render('Procurement/Deliveries/Show', ['delivery' => $delivery]);
    }

    public function edit(Delivery $delivery)
    {
        return Inertia::render('Procurement/Deliveries/Edit', [
            'delivery'       => $delivery,
            'deliveryOrders' => DeliveryOrder::where('status', 'printed')->get(['id', 'do_number']),
            'statuses'       => ['pending', 'in_transit', 'delivered', 'failed'],
        ]);
    }

    public function update(Request $request, Delivery $delivery)
    {
        $v = $request->validate([
            'delivery_order_id' => 'required|exists:delivery_orders,id',
            'departed_at'       => 'nullable|date',
            'arrived_at'        => 'nullable|date',
            'status'            => 'required|in:pending,in_transit,delivered,failed',
            'handover_notes'    => 'nullable|string',
        ]);

        $delivery->update($v);
        return redirect()->route('deliveries.index')->with('success', 'Pengantaran diperbarui.');
    }

    public function destroy(Delivery $delivery)
    {
        $delivery->delete();
        return redirect()->route('deliveries.index')->with('success', 'Pengantaran dihapus.');
    }
}
