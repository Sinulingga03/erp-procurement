<?php

namespace App\Http\Controllers\MasterData;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use App\Http\Controllers\Concerns\ClampsPerPage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\DB;

class CustomerController extends Controller
{
    use ClampsPerPage;

    public function index(Request $request): Response
    {
        $query = Customer::withCount(['vessels', 'customerPos']);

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

        $perPage = $this->perPage($request, 500);
        if ($this->wantsAll($request)) {
            $customers = $query->latest()->paginate($this->allRowsLimit())->withQueryString();
            return Inertia::render('MasterData/Customers/Index', [
                'customers' => $customers,
                'filters' => $request->only(['search', 'status', 'per_page']),
            ]);
        }
        if ($perPage <= 0) {
            $perPage = 500;
        }
        $customers = $query->latest()->paginate($perPage)->withQueryString();

        return Inertia::render('MasterData/Customers/Index', [
            'customers' => $customers,
            'filters' => $request->only(['search', 'status', 'per_page']),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('MasterData/Customers/Create');
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:20', Rule::unique('customers', 'code')->whereNull('deleted_at')],
            'name' => ['required', 'string', 'max:255', Rule::unique('customers', 'name')->whereNull('deleted_at')],
            'address' => 'nullable|string',
            'npwp' => 'nullable|string|max:50',
            'phone' => 'nullable|string|max:50',
            'email' => 'nullable|email|max:100',
            'contacts' => 'nullable|array',
            'contacts.*.name' => 'nullable|string|max:100',
            'contacts.*.role' => 'nullable|string|max:100',
            'contacts.*.phone' => 'nullable|string|max:50',
            'contacts.*.email' => 'nullable|email|max:100',
            'is_active' => 'boolean',
        ]);

        Customer::create($validated);

        return redirect()->route('customers.index')->with('success', 'Customer berhasil ditambahkan.');
    }

    public function show(Customer $customer): Response
    {
        $customer->load(['vessels', 'customerPos' => fn($q) => $q->latest()->limit(5)]);
        return Inertia::render('MasterData/Customers/Show', [
            'customer' => $customer,
        ]);
    }

    public function edit(Customer $customer): Response
    {
        return Inertia::render('MasterData/Customers/Edit', [
            'customer' => $customer,
        ]);
    }

    public function update(Request $request, Customer $customer)
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:20', Rule::unique('customers', 'code')->ignore($customer->id)],
            'name' => ['required', 'string', 'max:255', Rule::unique('customers', 'name')->ignore($customer->id)->whereNull('deleted_at')],
            'address' => 'nullable|string',
            'npwp' => 'nullable|string|max:50',
            'phone' => 'nullable|string|max:50',
            'email' => 'nullable|email|max:100',
            'contacts' => 'nullable|array',
            'contacts.*.name' => 'nullable|string|max:100',
            'contacts.*.role' => 'nullable|string|max:100',
            'contacts.*.phone' => 'nullable|string|max:50',
            'contacts.*.email' => 'nullable|email|max:100',
            'is_active' => 'boolean',
        ]);

        $customer->update($validated);

        return redirect()->route('customers.index')->with('success', 'Customer berhasil diperbarui.');
    }

    public function destroy(Customer $customer)
    {
        $customer->delete();
        return redirect()->route('customers.index')->with('success', 'Customer berhasil dihapus (soft delete).');
    }
}
