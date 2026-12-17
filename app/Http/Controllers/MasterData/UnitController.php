<?php

namespace App\Http\Controllers\MasterData;

use App\Http\Controllers\Concerns\ClampsPerPage;
use App\Http\Controllers\Controller;
use App\Models\Unit;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class UnitController extends Controller
{
    use ClampsPerPage;

    public function index(Request $request): Response
    {
        $query = Unit::withCount(['items']);

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('code', 'like', "%{$search}%")
                    ->orWhere('name', 'like', "%{$search}%");
            });
        }

        if ($request->filled('status')) {
            $query->where('is_active', $request->status === 'active');
        }

        $perPage = $this->perPage($request, 500);
        if ($this->wantsAll($request)) {
            $units = $query->latest()->limit($this->allRowsLimit())->get();

            return Inertia::render('MasterData/Units/Index', [
                'units' => $units,
                'filters' => $request->only(['search', 'status', 'per_page']),
            ]);
        }

        $units = $query->latest()->paginate($perPage)->withQueryString();

        return Inertia::render('MasterData/Units/Index', [
            'units' => $units,
            'filters' => $request->only(['search', 'status', 'per_page']),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('MasterData/Units/Create');
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'code' => 'required|string|max:10|unique:units,code',
            'name' => 'required|string|max:50',
            'is_active' => 'boolean',
        ]);

        Unit::create($validated);

        return redirect()->route('units.index')->with('success', 'Satuan berhasil ditambahkan.');
    }

    public function show(Unit $unit): Response
    {
        $unit->load(['items' => fn ($q) => $q->limit(10)]);

        return Inertia::render('MasterData/Units/Show', [
            'unit' => $unit,
        ]);
    }

    public function edit(Unit $unit): Response
    {
        return Inertia::render('MasterData/Units/Edit', [
            'unit' => $unit,
        ]);
    }

    public function update(Request $request, Unit $unit)
    {
        $validated = $request->validate([
            'code' => 'required|string|max:10|unique:units,code,'.$unit->id,
            'name' => 'required|string|max:50',
            'is_active' => 'boolean',
        ]);

        $unit->update($validated);

        return redirect()->route('units.index')->with('success', 'Satuan berhasil diperbarui.');
    }

    public function destroy(Unit $unit)
    {
        $unit->delete();

        return redirect()->route('units.index')->with('success', 'Satuan berhasil dihapus (soft delete).');
    }
}
