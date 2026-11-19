<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Spatie\Activitylog\Models\Activity;

class DashboardController extends Controller
{
    public function __invoke()
    {
        $today = now()->toDateString();

        // Stats
        $requestsQuery = DB::table('requests')->whereNull('deleted_at');
        $activeRequests = (clone $requestsQuery)->whereNotIn('status', ['completed', 'complete', 'cancelled'])->count();
        $pendingReceipts = DB::table('vendor_pos')->whereNull('deleted_at')
            ->whereIn('status', ['issued', 'confirmed', 'partially_received'])->count();
        $dueInvoicesCount = DB::table('tukar_fakturs')->whereNull('deleted_at')
            ->whereNotIn('status', ['paid', 'cancelled'])
            ->whereBetween('due_date', [$today, now()->addDays(7)->toDateString()])->count();
        $unsignedDOs = DB::table('delivery_orders')->whereNull('deleted_at')
            ->whereNull('signed_do_path')->whereNotIn('status', ['cancelled'])->count();

        // Activities: only request/quotation documents with a real status event
        $activities = Activity::query()
            ->with('causer')
            ->whereIn('subject_type', [\App\Models\Request::class, \App\Models\Quotation::class])
            ->latest('created_at')
            ->limit(150)
            ->get()
            ->filter(function ($activity) {
                $props = $activity->properties ?? collect();
                if ($activity->subject_type === \App\Models\Request::class) {
                    return isset($props['attributes']['status']) || $activity->event === 'created';
                }
                return true;
            })
            ->take(30)
            ->values();

        $reqIds = $activities->where('subject_type', \App\Models\Request::class)->pluck('subject_id')->unique();
        $quoIds = $activities->where('subject_type', \App\Models\Quotation::class)->pluck('subject_id')->unique();

        // Requests map
        $requestDocs = DB::table('requests')
            ->leftJoin('vessels', 'requests.vessel_id', '=', 'vessels.id')
            ->leftJoin('customers', 'requests.customer_id', '=', 'customers.id')
            ->whereIn('requests.id', $reqIds)
            ->select('requests.id', 'requests.request_number as number', 'requests.status', 'vessels.name as vessel', 'customers.code as company')
            ->get()->keyBy('id');

        // Quotations map (join to request for vessel/company)
        $quotationDocs = DB::table('quotations')
            ->leftJoin('requests', 'quotations.request_id', '=', 'requests.id')
            ->leftJoin('vessels', 'requests.vessel_id', '=', 'vessels.id')
            ->leftJoin('customers', 'requests.customer_id', '=', 'customers.id')
            ->whereIn('quotations.id', $quoIds)
            ->select('quotations.id', 'quotations.quotation_number as number', 'quotations.status', 'vessels.name as vessel', 'customers.code as company')
            ->get()->keyBy('id');

        $rows = $activities->map(function ($activity) use ($requestDocs, $quotationDocs) {
            $props = $activity->properties ?? collect();
            if ($activity->subject_type === \App\Models\Request::class) {
                $doc = $requestDocs->get($activity->subject_id);
                $status = $props['attributes']['status'] ?? $doc->status ?? 'activity';
            } else {
                $doc = $quotationDocs->get($activity->subject_id);
                $status = $doc->status ?? 'activity';
            }
            return [
                'id' => $activity->id,
                'created_at' => $activity->created_at,
                'document_number' => $doc->number ?? class_basename($activity->subject_type) . ' #' . $activity->subject_id,
                'vessel_name' => $doc->vessel ?? '—',
                'company_code' => $doc->company ?? '—',
                'status' => (string) $status,
                'actor_name' => $activity->causer?->name ?? 'Sistem',
            ];
        })->values();

        // Due invoices
        $dueInvoices = DB::table('tukar_fakturs')
            ->join('vendors', 'tukar_fakturs.vendor_id', '=', 'vendors.id')
            ->join('companies', 'tukar_fakturs.company_id', '=', 'companies.id')
            ->whereNull('tukar_fakturs.deleted_at')
            ->whereNotIn('tukar_fakturs.status', ['paid', 'cancelled'])
            ->whereBetween('tukar_fakturs.due_date', [$today, now()->addDays(7)->toDateString()])
            ->orderBy('tukar_fakturs.due_date')
            ->limit(8)
            ->get(['tukar_fakturs.id', 'tukar_fakturs.tf_number as invoice_number', 'vendors.name as vendor_name', 'companies.code as company_code', 'tukar_fakturs.due_date'])
            ->map(fn ($row) => array_merge((array) $row, [
                'days_left' => (int) now()->startOfDay()->diffInDays(\Carbon\Carbon::parse($row->due_date)->startOfDay()),
            ]));

        return Inertia::render('Dashboard', [
            'stats' => [
                'activeRequests' => $activeRequests,
                'pendingReceipts' => $pendingReceipts,
                'dueInvoicesCount' => $dueInvoicesCount,
                'unsignedDOs' => $unsignedDOs,
            ],
            'activities' => $rows,
            'dueInvoices' => $dueInvoices,
        ]);
    }
}
