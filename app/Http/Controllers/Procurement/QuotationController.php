<?php

namespace App\Http\Controllers\Procurement;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Item;
use App\Models\Pic;
use App\Models\Quotation;
use App\Models\QuotationItem;
use App\Models\QuotationRevision;
use App\Models\Request as ProcurementRequest;
use App\Models\User;
use App\Services\DocumentNumberService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use App\Http\Controllers\Concerns\ClampsPerPage;

class QuotationController extends Controller
{
    use ClampsPerPage;

    public function index(Request $request)
    {
        $query = Quotation::with(['company', 'request', 'pic']);
        if ($request->filled('search')) {
            $s = $request->search;
            $query->where(fn($q) => $q->where('quotation_number', 'like', "%{$s}%"));
        }
        return Inertia::render('Procurement/Quotations/Index', [
            'items' => $query->orderBy('quotation_date', 'desc')->paginate($this->perPage($request, 15))->withQueryString(),
            'filters' => $request->only(['search', 'status', 'per_page']),
        ]);
    }

    public function create()
    {
        return Inertia::render('Procurement/Quotations/Create', [
            'companies' => Company::where('is_active', true)->get(['id', 'name', 'code']),
            'requests'  => ProcurementRequest::with('customer')->get(['id', 'request_number', 'customer_id']),
            'pics'      => User::get(['id', 'name']),
            'items'     => Item::where('is_active', true)->get(['id', 'code', 'name', 'unit_id']),
        ]);
    }

    public function store(Request $request)
    {
        $v = $request->validate([
            'company_id'   => 'required|exists:companies,id',
            'request_id'   => 'required|exists:requests,id',
            'pic_id'       => 'required|exists:users,id',
            'quotation_date' => 'required|date',
            'notes'        => 'nullable|string',
            'items'        => 'required|array|min:1',
            'items.*.item_id'   => 'required|exists:items,id',
            'items.*.quantity'  => 'required|numeric|min:0.01',
            'items.*.unit_price'=> 'required|numeric|min:0',
            'items.*.notes'     => 'nullable|string',
        ]);

        $company = Company::findOrFail($v['company_id']);

        return DB::transaction(function () use ($v, $company) {
            // Generate quotation number
            $docService = app(DocumentNumberService::class);
            $number = $docService->generate($company, 'quotation');

            $quotation = Quotation::create([
                'quotation_number' => $number,
                'company_id'       => $v['company_id'],
                'request_id'       => $v['request_id'],
                'pic_id'           => $v['pic_id'],
                'quotation_date'   => $v['quotation_date'],
                'status'           => 'draft',
                'current_revision' => 1,
                'notes'            => $v['notes'] ?? null,
            ]);

            // Create revision 1
            $revision = QuotationRevision::create([
                'quotation_id'     => $quotation->id,
                'revision_number'  => 1,
                'company_id'       => $v['company_id'],
                'pic_id'           => $v['pic_id'],
                'revision_date'    => $v['quotation_date'],
                'revision_reason'  => 'Initial revision',
                'status'           => 'draft',
            ]);

            // Create items linked to revision
            foreach ($v['items'] as $item) {
                QuotationItem::create([
                    'quotation_revision_id' => $revision->id,
                    'item_id'               => $item['item_id'],
                    'quantity'              => $item['quantity'],
                    'unit_price'            => $item['unit_price'],
                    'total_price'           => $item['quantity'] * $item['unit_price'],
                    'notes'                 => $item['notes'] ?? null,
                ]);
            }

            return redirect()->route('quotations.index')->with('success', "Quotation {$number} dibuat.");
        });
    }

    public function show(Quotation $quotation)
    {
        $quotation->load(['company', 'request.customer', 'pic', 'currentRevision.items.item.unit']);
        return Inertia::render('Procurement/Quotations/Show', ['quotation' => $quotation]);
    }

    public function edit(Quotation $quotation)
    {
        $quotation->load('currentRevision.items');
        return Inertia::render('Procurement/Quotations/Edit', [
            'quotation' => $quotation,
            'companies' => Company::where('is_active', true)->get(['id', 'name', 'code']),
            'requests'  => ProcurementRequest::with('customer')->get(['id', 'request_number', 'customer_id']),
            'pics'      => User::get(['id', 'name']),
            'items'     => Item::where('is_active', true)->get(['id', 'code', 'name', 'unit_id']),
        ]);
    }

    public function update(Request $request, Quotation $quotation)
    {
        $v = $request->validate([
            'company_id'    => 'required|exists:companies,id',
            'request_id'    => 'required|exists:requests,id',
            'pic_id'        => 'required|exists:users,id',
            'quotation_date'=> 'required|date',
            'notes'         => 'nullable|string',
            'items'         => 'required|array|min:1',
            'items.*.item_id'   => 'required|exists:items,id',
            'items.*.quantity'  => 'required|numeric|min:0.01',
            'items.*.unit_price'=> 'required|numeric|min:0',
            'items.*.notes'     => 'nullable|string',
        ]);

        return DB::transaction(function () use ($v, $quotation) {
            $nextRev = $quotation->current_revision + 1;

            $revision = QuotationRevision::create([
                'quotation_id'     => $quotation->id,
                'revision_number'  => $nextRev,
                'company_id'       => $v['company_id'],
                'pic_id'           => $v['pic_id'],
                'revision_date'    => $v['quotation_date'],
                'revision_reason'  => 'Revision update',
                'status'           => 'draft',
            ]);

            foreach ($v['items'] as $item) {
                QuotationItem::create([
                    'quotation_revision_id' => $revision->id,
                    'item_id'               => $item['item_id'],
                    'quantity'              => $item['quantity'],
                    'unit_price'            => $item['unit_price'],
                    'total_price'           => $item['quantity'] * $item['unit_price'],
                    'notes'                 => $item['notes'] ?? null,
                ]);
            }

            $quotation->update([
                'company_id'       => $v['company_id'],
                'request_id'       => $v['request_id'],
                'pic_id'           => $v['pic_id'],
                'quotation_date'   => $v['quotation_date'],
                'current_revision' => $nextRev,
                'notes'            => $v['notes'] ?? null,
            ]);

            return redirect()->route('quotations.index')->with('success', 'Quotation diperbarui (revisi baru).');
        });
    }

    public function destroy(Quotation $quotation)
    {
        $quotation->delete();
        return redirect()->route('quotations.index')->with('success', 'Quotation dihapus.');
    }
}
