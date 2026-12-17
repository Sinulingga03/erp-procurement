<?php

namespace App\Http\Controllers\MasterData;

use App\Http\Controllers\Concerns\ClampsPerPage;
use App\Http\Controllers\Controller;
use App\Models\Item;
use App\Models\Unit;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ItemController extends Controller
{
    use ClampsPerPage;

    public function index(Request $request): Response
    {
        $query = Item::with('unit')->withCount(['vendorQuotationItems', 'vendorPoItems', 'goodsReceiptItems']);

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('code', 'like', "%{$search}%")
                    ->orWhere('name', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%");
            });
        }

        if ($request->filled('type')) {
            $query->where('type', $request->type);
        }

        if ($request->filled('unit_id')) {
            $query->where('unit_id', $request->unit_id);
        }

        if ($request->filled('status')) {
            $query->where('is_active', $request->status === 'active');
        }

        $perPage = $this->perPage($request, 15);
        $items = $query->latest()->paginate($perPage)->withQueryString();

        return Inertia::render('MasterData/Items/Index', [
            'items' => $items,
            'units' => Unit::where('is_active', true)->select('id', 'code', 'name')->get(),
            'filters' => $request->only(['search', 'type', 'unit_id', 'status', 'per_page']),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('MasterData/Items/Create', [
            'units' => Unit::where('is_active', true)->select('id', 'code', 'name')->get(),
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'code' => 'required|string|max:30|unique:items,code',
            'name' => 'required|string|max:255',
            'type' => 'required|string|max:50',
            'unit_id' => 'required|exists:units,id',
            'description' => 'nullable|string',
            'standard_price' => 'nullable|numeric|min:0',
            'is_active' => 'boolean',
        ]);

        Item::create($validated);

        return redirect()->route('items.index')->with('success', 'Item berhasil ditambahkan.');
    }

    public function show(Item $item): Response
    {
        $item->load(['unit', 'vendorQuotationItems' => fn ($q) => $q->latest()->limit(5), 'vendorPoItems' => fn ($q) => $q->latest()->limit(5)]);

        return Inertia::render('MasterData/Items/Show', [
            'item' => $item,
        ]);
    }

    public function edit(Item $item): Response
    {
        return Inertia::render('MasterData/Items/Edit', [
            'item' => $item,
            'units' => Unit::where('is_active', true)->select('id', 'code', 'name')->get(),
        ]);
    }

    public function update(Request $request, Item $item)
    {
        $validated = $request->validate([
            'code' => 'required|string|max:30|unique:items,code,'.$item->id,
            'name' => 'required|string|max:255',
            'type' => 'required|string|max:50',
            'unit_id' => 'required|exists:units,id',
            'description' => 'nullable|string',
            'standard_price' => 'nullable|numeric|min:0',
            'is_active' => 'boolean',
        ]);

        $item->update($validated);

        return redirect()->route('items.index')->with('success', 'Item berhasil diperbarui.');
    }

    public function destroy(Item $item)
    {
        $item->delete();

        return redirect()->route('items.index')->with('success', 'Item berhasil dihapus (soft delete).');
    }
}
