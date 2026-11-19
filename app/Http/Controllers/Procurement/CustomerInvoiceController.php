<?php

namespace App\Http\Controllers\Procurement;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Customer;
use App\Models\CustomerInvoice;
use App\Models\CustomerInvoiceItem;
use App\Models\DeliveryOrder;
use App\Models\Item;
use App\Services\DocumentNumberService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use App\Http\Controllers\Concerns\ClampsPerPage;

class CustomerInvoiceController extends Controller
{
    use ClampsPerPage;

    public function index(Request $request)
    {
        $query = CustomerInvoice::with(['customer', 'company', 'deliveryOrder']);
        if ($request->filled('search')) {
            $s = $request->search;
            $query->where(fn($q) => $q->where('invoice_number', 'like', "%{$s}%"));
        }
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }
        return Inertia::render('Procurement/CustomerInvoices/Index', [
            'items' => $query->orderBy('invoice_date', 'desc')->paginate($this->perPage($request, 15))->withQueryString(),
            'filters' => $request->only(['search', 'status', 'per_page']),
        ]);
    }

    public function create()
    {
        return Inertia::render('Procurement/CustomerInvoices/Create', [
            'companies'      => Company::where('is_active', true)->get(['id', 'name', 'code']),
            'customers'      => Customer::where('is_active', true)->get(['id', 'name', 'code']),
            'deliveryOrders' => DeliveryOrder::where('status', 'delivered')->get(['id', 'do_number']),
            'items'          => Item::where('is_active', true)->get(['id', 'code', 'name', 'unit_id']),
        ]);
    }

    public function store(Request $request)
    {
        $v = $request->validate([
            'company_id'        => 'required|exists:companies,id',
            'customer_id'       => 'required|exists:customers,id',
            'delivery_order_id' => 'nullable|exists:delivery_orders,id',
            'invoice_date'      => 'required|date',
            'due_date'          => 'nullable|date',
            'tax_rate'          => 'nullable|numeric|min:0|max:100',
            'notes'             => 'nullable|string',
            'items'             => 'required|array|min:1',
            'items.*.item_id'   => 'required|exists:items,id',
            'items.*.quantity'  => 'required|numeric|min:0.01',
            'items.*.unit_price'=> 'required|numeric|min:0',
        ]);

        $company = Company::findOrFail($v['company_id']);

        return DB::transaction(function () use ($v, $company) {
            $docService = app(DocumentNumberService::class);
            $number = $docService->generate($company, 'customer_invoice');

            $subtotal = 0;
            foreach ($v['items'] as $it) {
                $subtotal += $it['quantity'] * $it['unit_price'];
            }
            $taxRate = $v['tax_rate'] ?? 0;
            $taxAmount = $subtotal * $taxRate / 100;
            $total = $subtotal + $taxAmount;

            $invoice = CustomerInvoice::create([
                'invoice_number'    => $number,
                'company_id'        => $v['company_id'],
                'customer_id'       => $v['customer_id'],
                'delivery_order_id' => $v['delivery_order_id'],
                'invoice_date'      => $v['invoice_date'],
                'due_date'          => $v['due_date'],
                'subtotal'          => $subtotal,
                'tax_rate'          => $taxRate,
                'tax_amount'        => $taxAmount,
                'total_amount'      => $total,
                'status'            => 'draft',
                'notes'             => $v['notes'] ?? null,
            ]);

            foreach ($v['items'] as $it) {
                CustomerInvoiceItem::create([
                    'customer_invoice_id' => $invoice->id,
                    'item_id'             => $it['item_id'],
                    'quantity'            => $it['quantity'],
                    'unit_price'          => $it['unit_price'],
                    'total_price'         => $it['quantity'] * $it['unit_price'],
                ]);
            }

            return redirect()->route('customer-invoices.index')->with('success', "Invoice Customer {$number} dibuat.");
        });
    }

    public function show(CustomerInvoice $customerInvoice)
    {
        $customerInvoice->load(['customer', 'company', 'deliveryOrder', 'items.item.unit']);
        return Inertia::render('Procurement/CustomerInvoices/Show', ['customerInvoice' => $customerInvoice]);
    }

    public function edit(CustomerInvoice $customerInvoice)
    {
        $customerInvoice->load('items');
        return Inertia::render('Procurement/CustomerInvoices/Edit', [
            'customerInvoice' => $customerInvoice,
            'companies'       => Company::where('is_active', true)->get(['id', 'name', 'code']),
            'customers'       => Customer::where('is_active', true)->get(['id', 'name', 'code']),
            'deliveryOrders'  => DeliveryOrder::where('status', 'delivered')->get(['id', 'do_number']),
            'items'           => Item::where('is_active', true)->get(['id', 'code', 'name', 'unit_id']),
        ]);
    }

    public function update(Request $request, CustomerInvoice $customerInvoice)
    {
        $v = $request->validate([
            'invoice_date'  => 'required|date',
            'due_date'      => 'nullable|date',
            'tax_rate'      => 'nullable|numeric|min:0|max:100',
            'notes'         => 'nullable|string',
            'items'         => 'required|array|min:1',
            'items.*.item_id'  => 'required|exists:items,id',
            'items.*.quantity' => 'required|numeric|min:0.01',
            'items.*.unit_price'=> 'required|numeric|min:0',
        ]);

        return DB::transaction(function () use ($v, $customerInvoice) {
            $subtotal = 0;
            foreach ($v['items'] as $it) {
                $subtotal += $it['quantity'] * $it['unit_price'];
            }
            $taxRate = $v['tax_rate'] ?? 0;
            $taxAmount = $subtotal * $taxRate / 100;
            $total = $subtotal + $taxAmount;

            $customerInvoice->items()->delete();

            foreach ($v['items'] as $it) {
                CustomerInvoiceItem::create([
                    'customer_invoice_id' => $customerInvoice->id,
                    'item_id'             => $it['item_id'],
                    'quantity'            => $it['quantity'],
                    'unit_price'          => $it['unit_price'],
                    'total_price'         => $it['quantity'] * $it['unit_price'],
                ]);
            }

            $customerInvoice->update([
                'invoice_date'  => $v['invoice_date'],
                'due_date'      => $v['due_date'],
                'subtotal'      => $subtotal,
                'tax_rate'      => $taxRate,
                'tax_amount'    => $taxAmount,
                'total_amount'  => $total,
                'notes'         => $v['notes'] ?? null,
            ]);

            return redirect()->route('customer-invoices.index')->with('success', 'Invoice Customer diperbarui.');
        });
    }

    public function destroy(CustomerInvoice $customerInvoice)
    {
        $customerInvoice->delete();
        return redirect()->route('customer-invoices.index')->with('success', 'Invoice Customer dihapus.');
    }
}
