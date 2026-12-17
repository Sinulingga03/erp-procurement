<?php

namespace App\Http\Controllers\MasterData;

use App\Http\Controllers\Concerns\ClampsPerPage;
use App\Http\Controllers\Controller;
use App\Models\Vendor;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class VendorController extends Controller
{
    use ClampsPerPage;

    public function index(Request $request): Response
    {
        $query = Vendor::withCount(['vendorPos', 'vendorInvoices']);

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('code', 'like', "%{$search}%")
                    ->orWhere('name', 'like', "%{$search}%")
                    ->orWhere('npwp', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%");
            });
        }

        if ($request->filled('status')) {
            $query->where('is_active', $request->status === 'active');
        }

        $perPage = $this->perPage($request, 15);
        $vendors = $query->latest()->paginate($perPage)->withQueryString();

        return Inertia::render('MasterData/Vendors/Index', [
            'vendors' => $vendors,
            'filters' => $request->only(['search', 'status', 'per_page']),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('MasterData/Vendors/Create');
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'code' => 'required|string|max:20|unique:vendors,code',
            'name' => 'required|string|max:255',
            'address' => 'nullable|string',
            'npwp' => 'nullable|string|max:50',
            'phone' => 'nullable|string|max:50',
            'email' => 'nullable|email|max:100',
            'default_top_days' => 'nullable|integer|min:0|max:365',
            'contacts' => 'nullable|array',
            'contacts.*.name' => 'nullable|string|max:100',
            'contacts.*.role' => 'nullable|string|max:100',
            'contacts.*.phone' => 'nullable|string|max:50',
            'contacts.*.email' => 'nullable|email|max:100',
            'bank_accounts' => 'nullable|array',
            'bank_accounts.*.bank_name' => 'nullable|string|max:100',
            'bank_accounts.*.account_number' => 'nullable|string|max:50',
            'bank_accounts.*.account_holder' => 'nullable|string|max:100',
            'is_active' => 'boolean',
        ]);

        Vendor::create($validated);

        return redirect()->route('vendors.index')->with('success', 'Vendor berhasil ditambahkan.');
    }

    public function show(Vendor $vendor): Response
    {
        $vendor->load(['vendorPos' => fn ($q) => $q->latest()->limit(5), 'vendorInvoices' => fn ($q) => $q->latest()->limit(5)]);

        return Inertia::render('MasterData/Vendors/Show', [
            'vendor' => $vendor,
        ]);
    }

    public function edit(Vendor $vendor): Response
    {
        return Inertia::render('MasterData/Vendors/Edit', [
            'vendor' => $vendor,
        ]);
    }

    public function update(Request $request, Vendor $vendor)
    {
        $validated = $request->validate([
            'code' => 'required|string|max:20|unique:vendors,code,'.$vendor->id,
            'name' => 'required|string|max:255',
            'address' => 'nullable|string',
            'npwp' => 'nullable|string|max:50',
            'phone' => 'nullable|string|max:50',
            'email' => 'nullable|email|max:100',
            'default_top_days' => 'nullable|integer|min:0|max:365',
            'contacts' => 'nullable|array',
            'contacts.*.name' => 'nullable|string|max:100',
            'contacts.*.role' => 'nullable|string|max:100',
            'contacts.*.phone' => 'nullable|string|max:50',
            'contacts.*.email' => 'nullable|email|max:100',
            'bank_accounts' => 'nullable|array',
            'bank_accounts.*.bank_name' => 'nullable|string|max:100',
            'bank_accounts.*.account_number' => 'nullable|string|max:50',
            'bank_accounts.*.account_holder' => 'nullable|string|max:100',
            'is_active' => 'boolean',
        ]);

        $vendor->update($validated);

        return redirect()->route('vendors.index')->with('success', 'Vendor berhasil diperbarui.');
    }

    public function destroy(Vendor $vendor)
    {
        $vendor->delete();

        return redirect()->route('vendors.index')->with('success', 'Vendor berhasil dihapus (soft delete).');
    }
}
