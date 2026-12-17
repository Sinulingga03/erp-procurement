<?php

namespace App\Http\Controllers\MasterData;

use App\Http\Controllers\Concerns\ClampsPerPage;
use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Vessel;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class VesselController extends Controller
{
    use ClampsPerPage;

    public function index(Request $request): Response
    {
        $query = Vessel::with('customer')->withCount('customerPos');

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('code', 'like', "%{$search}%")
                    ->orWhere('name', 'like', "%{$search}%")
                    ->orWhere('type', 'like', "%{$search}%")
                    ->orWhereHas('customer', fn ($cq) => $cq->where('name', 'like', "%{$search}%"));
            });
        }

        if ($request->filled('type')) {
            $query->where('type', $request->type);
        }

        if ($request->filled('customer_id')) {
            $query->where('customer_id', $request->customer_id);
        }

        if ($request->filled('status')) {
            $query->where('is_active', $request->status === 'active');
        }

        $perPage = $this->perPage($request, 500);
        if ($this->wantsAll($request)) {
            $vessels = $query->latest()->paginate($this->allRowsLimit())->withQueryString();

            return Inertia::render('MasterData/Vessels/Index', [
                'vessels' => $vessels,
                'customers' => Customer::where('is_active', true)->select('id', 'name', 'code')->get(),
                'filters' => $request->only(['search', 'type', 'customer_id', 'status', 'per_page']),
            ]);
        }
        if ($perPage <= 0) {
            $perPage = 500;
        }
        $vessels = $query->latest()->paginate($perPage)->withQueryString();

        return Inertia::render('MasterData/Vessels/Index', [
            'vessels' => $vessels,
            'customers' => Customer::where('is_active', true)->select('id', 'name', 'code')->get(),
            'filters' => $request->only(['search', 'type', 'customer_id', 'status', 'per_page']),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('MasterData/Vessels/Create', [
            'customers' => Customer::where('is_active', true)->select('id', 'name', 'code')->get(),
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'customer_id' => 'required|exists:customers,id',
            'code' => 'required|string|max:20|unique:vessels,code',
            'name' => 'required|string|max:255',
            'type' => 'required|string|max:50',
            'flag' => 'nullable|string|max:50',
            'gross_tonnage' => 'nullable|numeric|min:0',
            'is_active' => 'boolean',
        ]);

        Vessel::create($validated);

        return redirect()->route('vessels.index')->with('success', 'Kapal berhasil ditambahkan.');
    }

    public function show(Vessel $vessel): Response
    {
        $vessel->load(['customer', 'customerPos' => fn ($q) => $q->latest()->limit(5)]);

        return Inertia::render('MasterData/Vessels/Show', [
            'vessel' => $vessel,
        ]);
    }

    public function edit(Vessel $vessel): Response
    {
        return Inertia::render('MasterData/Vessels/Edit', [
            'vessel' => $vessel,
            'customers' => Customer::where('is_active', true)->select('id', 'name', 'code')->get(),
        ]);
    }

    public function update(Request $request, Vessel $vessel)
    {
        $validated = $request->validate([
            'customer_id' => 'required|exists:customers,id',
            'code' => 'required|string|max:20|unique:vessels,code,'.$vessel->id,
            'name' => 'required|string|max:255',
            'type' => 'required|string|max:50',
            'flag' => 'nullable|string|max:50',
            'gross_tonnage' => 'nullable|numeric|min:0',
            'is_active' => 'boolean',
        ]);

        $vessel->update($validated);

        return redirect()->route('vessels.index')->with('success', 'Kapal berhasil diperbarui.');
    }

    public function destroy(Vessel $vessel)
    {
        $vessel->delete();

        return redirect()->route('vessels.index')->with('success', 'Kapal berhasil dihapus (soft delete).');
    }
}
