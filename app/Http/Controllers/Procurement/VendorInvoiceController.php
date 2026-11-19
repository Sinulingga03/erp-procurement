<?php

namespace App\Http\Controllers\Procurement;

use App\Http\Controllers\Controller;
use App\Models\Vendor;
use App\Models\VendorInvoice;
use App\Models\VendorPo;
use App\Services\DocumentNumberService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use App\Http\Controllers\Concerns\ClampsPerPage;

class VendorInvoiceController extends Controller
{
    use ClampsPerPage;

    public function index(Request $request)
    {
        $query = VendorInvoice::with(['vendor', 'vendorPo']);
        if ($request->filled('search')) {
            $s = $request->search;
            $query->where(fn($q) => $q->where('invoice_number', 'like', "%{$s}%"));
        }
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }
        return Inertia::render('Procurement/VendorInvoices/Index', [
            'items' => $query->orderBy('invoice_date', 'desc')->paginate($this->perPage($request, 15))->withQueryString(),
            'filters' => $request->only(['search', 'status', 'per_page']),
        ]);
    }

    public function create()
    {
        return Inertia::render('Procurement/VendorInvoices/Create', [
            'vendors'  => Vendor::where('is_active', true)->get(['id', 'name', 'code']),
            'vendorPos'=> VendorPo::where('status', 'confirmed')->with('vendor')->get(['id', 'po_number', 'vendor_id']),
        ]);
    }

    public function store(Request $request)
    {
        $v = $request->validate([
            'vendor_id'       => 'required|exists:vendors,id',
            'vendor_po_id'    => 'required|exists:vendor_pos,id',
            'invoice_number'  => 'required|string|unique:vendor_invoices,invoice_number',
            'invoice_date'    => 'required|date',
            'received_date'   => 'required|date',
            'amount'          => 'required|numeric|min:0',
            'status'          => 'nullable|string',
            'notes'           => 'nullable|string',
        ]);

        VendorInvoice::create(array_merge($v, [
            'status' => $v['status'] ?? 'draft',
        ]));

        return redirect()->route('vendor-invoices.index')->with('success', "Invoice Vendor {$v['invoice_number']} dicatat.");
    }

    public function show(VendorInvoice $vendorInvoice)
    {
        $vendorInvoice->load(['vendor', 'vendorPo.vendor']);
        return Inertia::render('Procurement/VendorInvoices/Show', ['vendorInvoice' => $vendorInvoice]);
    }

    public function edit(VendorInvoice $vendorInvoice)
    {
        return Inertia::render('Procurement/VendorInvoices/Edit', [
            'vendorInvoice' => $vendorInvoice,
            'vendors'       => Vendor::where('is_active', true)->get(['id', 'name', 'code']),
            'vendorPos'     => VendorPo::where('status', 'confirmed')->with('vendor')->get(['id', 'po_number', 'vendor_id']),
        ]);
    }

    public function update(Request $request, VendorInvoice $vendorInvoice)
    {
        $v = $request->validate([
            'invoice_date'  => 'required|date',
            'received_date' => 'required|date',
            'amount'        => 'required|numeric|min:0',
            'status'        => 'nullable|string',
            'notes'         => 'nullable|string',
        ]);

        $vendorInvoice->update($v);
        return redirect()->route('vendor-invoices.index')->with('success', 'Invoice Vendor diperbarui.');
    }

    public function destroy(VendorInvoice $vendorInvoice)
    {
        $vendorInvoice->delete();
        return redirect()->route('vendor-invoices.index')->with('success', 'Invoice Vendor dihapus.');
    }
}
