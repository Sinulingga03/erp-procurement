<?php

namespace App\Http\Controllers\Procurement;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Vendor;
use App\Models\VendorInvoice;
use App\Models\TukarFaktur;
use App\Services\DocumentNumberService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use App\Http\Controllers\Concerns\ClampsPerPage;

class TukarFakturController extends Controller
{
    use ClampsPerPage;

    public function index(Request $request)
    {
        $query = TukarFaktur::with(['company:id,code,name', 'vendor:id,code,name', 'vendorInvoice:id,invoice_number']);

        if ($request->filled('search')) {
            $s = $request->search;
            $query->where(fn ($q) => $q
                ->where('tf_number', 'like', "%{$s}%")
                ->orWhere('po_sillo', 'like', "%{$s}%")
                ->orWhere('do_sillo', 'like', "%{$s}%")
                ->orWhere('notes', 'like', "%{$s}%")
                ->orWhereHas('vendor', fn ($v) => $v->where('name', 'like', "%{$s}%")));
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->filled('vendor_id')) {
            $query->where('vendor_id', $request->vendor_id);
        }

        $perPage = $this->perPage($request, 15);
        if (! in_array($perPage, [10, 15, 25, 50, 100], true)) {
            $perPage = 15;
        }

        return Inertia::render('Procurement/TukarFaktur/Index', [
            'items' => $query->orderByDesc('tf_date')
                ->orderByDesc('id')
                ->paginate($perPage)
                ->withQueryString(),
            'filters' => [
                'search'    => $request->query('search', ''),
                'status'    => $request->query('status', ''),
                'vendor_id' => $request->query('vendor_id', ''),
                'per_page'  => $perPage,
            ],
            'vendors' => Vendor::where('is_active', true)
                ->orderBy('name')
                ->get(['id', 'code', 'name']),
        ]);
    }

    public function create()
    {
        return Inertia::render('Procurement/TukarFaktur/Create', [
            'companies'      => Company::where('is_active', true)->get(['id', 'name', 'code']),
            'vendors'        => Vendor::where('is_active', true)->get(['id', 'name', 'code']),
            'vendorInvoices' => VendorInvoice::where('status', 'draft')->with('vendor')->get(['id', 'invoice_number', 'vendor_id']),
        ]);
    }

    public function store(Request $request)
    {
        $v = $request->validate([
            'company_id'       => 'required|exists:companies,id',
            'vendor_id'        => 'required|exists:vendors,id',
            'vendor_invoice_id'=> 'nullable|exists:vendor_invoices,id',
            'tf_date'          => 'required|date',
            'top_days'         => 'required|integer|min:0',
            'due_date'         => 'required|date',
            'total_amount'     => 'required|numeric|min:0',
            'po_sillo'         => 'nullable|string',
            'do_sillo'         => 'nullable|string',
            'notes'            => 'nullable|string',
        ]);

        $company = Company::findOrFail($v['company_id']);

        return DB::transaction(function () use ($v, $company) {
            $docService = app(DocumentNumberService::class);
            try {
                $number = $docService->generate($company, 'tukar_faktur');
            } catch (\Exception $e) {
                // Fallback if counter not configured
                $year = now()->year;
                $seq = TukarFaktur::where('company_id', $company->id)->whereYear('tf_date', $year)->count() + 1;
                $number = sprintf('TF-%s-%s-%04d', $company->code, $year, $seq);
            }

            TukarFaktur::create(array_merge($v, [
                'tf_number' => $number,
                'status'    => 'draft',
            ]));

            return redirect()->route('tukar-fakturs.index')->with('success', "Tukar Faktur {$number} dibuat.");
        });
    }

    public function show(TukarFaktur $tukarFaktur)
    {
        $tukarFaktur->load(['company', 'vendor', 'vendorInvoice']);
        return Inertia::render('Procurement/TukarFaktur/Show', ['tukarFaktur' => $tukarFaktur]);
    }

    public function edit(TukarFaktur $tukarFaktur)
    {
        return Inertia::render('Procurement/TukarFaktur/Edit', [
            'tukarFaktur'      => $tukarFaktur,
            'companies'        => Company::where('is_active', true)->get(['id', 'name', 'code']),
            'vendors'          => Vendor::where('is_active', true)->get(['id', 'name', 'code']),
            'vendorInvoices'   => VendorInvoice::where('status', 'draft')->with('vendor')->get(['id', 'invoice_number', 'vendor_id']),
        ]);
    }

    public function update(Request $request, TukarFaktur $tukarFaktur)
    {
        $v = $request->validate([
            'company_id'        => 'required|exists:companies,id',
            'vendor_id'         => 'required|exists:vendors,id',
            'vendor_invoice_id' => 'nullable|exists:vendor_invoices,id',
            'tf_date'           => 'required|date',
            'top_days'          => 'required|integer|min:0',
            'due_date'          => 'required|date',
            'total_amount'      => 'required|numeric|min:0',
            'po_sillo'          => 'nullable|string',
            'do_sillo'          => 'nullable|string',
            'notes'             => 'nullable|string',
            'status'            => 'nullable|in:draft,submitted,scheduled_payment,paid,cancelled',
        ]);

        $tukarFaktur->update($v);
        return redirect()->route('tukar-fakturs.index')->with('success', 'Tukar Faktur diperbarui.');
    }

    public function destroy(TukarFaktur $tukarFaktur)
    {
        $tukarFaktur->delete();
        return redirect()->route('tukar-fakturs.index')->with('success', 'Tukar Faktur dihapus.');
    }
}
