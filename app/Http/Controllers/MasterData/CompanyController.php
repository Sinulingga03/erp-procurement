<?php

namespace App\Http\Controllers\MasterData;

use App\Http\Controllers\Concerns\ClampsPerPage;
use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\DocumentCounter;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CompanyController extends Controller
{
    use ClampsPerPage;

    public function index(Request $request): Response
    {
        $query = Company::query();

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('code', 'like', "%{$search}%")
                    ->orWhere('name', 'like', "%{$search}%")
                    ->orWhere('npwp', 'like', "%{$search}%");
            });
        }

        if ($request->filled('status')) {
            if ($request->status === 'active') {
                $query->where('is_active', true);
            } elseif ($request->status === 'inactive') {
                $query->where('is_active', false);
            }
        }

        $perPage = $this->perPage($request, 15);
        $companies = $query->latest()->paginate($perPage)->withQueryString();

        return Inertia::render('MasterData/Companies/Index', [
            'companies' => $companies,
            'filters' => $request->only(['search', 'status', 'per_page']),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('MasterData/Companies/Create');
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'code' => 'required|string|max:10|unique:companies,code',
            'name' => 'required|string|max:255',
            'type' => 'required|in:PT,CV',
            'address' => 'nullable|string',
            'npwp' => 'nullable|string|max:50',
            'bank_accounts' => 'nullable|array',
            'logo' => 'nullable|string|max:255',
            'kop_surat' => 'nullable|string',
            'numbering_formats' => 'nullable|array',
            'is_active' => 'boolean',
        ]);

        $company = Company::create($validated);

        // Initialize document counters for this company
        $this->initializeCounters($company);

        return redirect()->route('companies.index')->with('success', 'Perusahaan berhasil ditambahkan.');
    }

    public function show(Company $company): Response
    {
        return Inertia::render('MasterData/Companies/Show', [
            'company' => $company->load('documentCounters'),
        ]);
    }

    public function edit(Company $company): Response
    {
        return Inertia::render('MasterData/Companies/Edit', [
            'company' => $company,
        ]);
    }

    public function update(Request $request, Company $company)
    {
        $validated = $request->validate([
            'code' => 'required|string|max:10|unique:companies,code,'.$company->id,
            'name' => 'required|string|max:255',
            'type' => 'required|in:PT,CV',
            'address' => 'nullable|string',
            'npwp' => 'nullable|string|max:50',
            'bank_accounts' => 'nullable|array',
            'logo' => 'nullable|string|max:255',
            'kop_surat' => 'nullable|string',
            'numbering_formats' => 'nullable|array',
            'is_active' => 'boolean',
        ]);

        $company->update($validated);

        return redirect()->route('companies.index')->with('success', 'Perusahaan berhasil diperbarui.');
    }

    public function destroy(Company $company)
    {
        $company->delete();

        return redirect()->route('companies.index')->with('success', 'Perusahaan berhasil dihapus (soft delete).');
    }

    public function toggleActive(Company $company)
    {
        $company->update(['is_active' => ! $company->is_active]);

        return back()->with('success', 'Status perusahaan diperbarui.');
    }

    private function initializeCounters(Company $company): void
    {
        $types = [
            'request', 'quotation', 'quotation_revision', 'customer_po',
            'vendor_pr', 'vendor_quotation', 'vendor_quotation_revision',
            'vendor_po', 'vendor_invoice', 'tukar_faktur',
            'goods_receipt', 'delivery_order', 'customer_invoice', 'payment',
        ];

        $year = now()->year;

        foreach ($types as $type) {
            DocumentCounter::firstOrCreate([
                'company_id' => $company->id,
                'document_type' => $type,
                'year' => $year,
            ], ['last_number' => 0]);
        }
    }
}
