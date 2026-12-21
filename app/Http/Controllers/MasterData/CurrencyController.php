<?php

namespace App\Http\Controllers\MasterData;

use App\Http\Controllers\Concerns\ClampsPerPage;
use App\Http\Controllers\Controller;
use App\Models\Currency;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CurrencyController extends Controller
{
    use ClampsPerPage;

    public function index(Request $request): Response
    {
        $query = Currency::withCount(['priceOptions']);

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

        $currencies = $query->orderBy('sort_order')->orderBy('code')->paginate($this->perPage($request, 50))->withQueryString();

        return Inertia::render('MasterData/Currencies/Index', [
            'currencies' => $currencies,
            'filters' => $request->only(['search', 'status', 'per_page']),
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'code' => 'required|string|max:10|unique:currencies,code',
            'name' => 'required|string|max:100',
            'symbol' => 'nullable|string|max:10',
            'is_active' => 'boolean',
            'sort_order' => 'nullable|integer|min:0',
        ]);

        $validated['code'] = strtoupper($validated['code']);
        Currency::create($validated);

        return redirect()->route('currencies.index')->with('success', 'Mata uang berhasil ditambahkan.');
    }

    public function update(Request $request, Currency $currency)
    {
        $validated = $request->validate([
            'code' => 'required|string|max:10|unique:currencies,code,'.$currency->id,
            'name' => 'required|string|max:100',
            'symbol' => 'nullable|string|max:10',
            'is_active' => 'boolean',
            'sort_order' => 'nullable|integer|min:0',
        ]);

        $validated['code'] = strtoupper($validated['code']);
        $currency->update($validated);

        return redirect()->route('currencies.index')->with('success', 'Mata uang berhasil diperbarui.');
    }

    public function destroy(Currency $currency)
    {
        if ($currency->priceOptions()->exists()) {
            return back()->with('error', 'Mata uang dipakai opsi harga sehingga tidak dapat dihapus.');
        }

        $currency->delete();

        return redirect()->route('currencies.index')->with('success', 'Mata uang berhasil dihapus (soft delete).');
    }
}
