<?php

namespace App\Http\Controllers;

use App\Models\Quotation;
use App\Models\Request as RequestModel;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Spatie\Activitylog\Models\Activity;

class DashboardController extends Controller
{
    public function __invoke()
    {
        $user = request()->user();
        $today = now()->toDateString();
        $showTukarFaktur = $user?->hasRole('it-admin') ?? false;

        // Stats
        $requestsQuery = DB::table('requests')->whereNull('deleted_at');
        $activeRequests = (clone $requestsQuery)->whereNotIn('status', ['completed', 'complete', 'cancelled'])->count();
        $pendingReceipts = $showTukarFaktur
            ? DB::table('vendor_pos')->whereNull('deleted_at')
                ->whereIn('status', ['issued', 'confirmed', 'partially_received'])->count()
            : 0;
        $dueInvoicesCount = $showTukarFaktur
            ? DB::table('tukar_fakturs')->whereNull('deleted_at')
                ->whereNotIn('status', ['paid', 'cancelled'])
                ->whereBetween('due_date', [$today, now()->addDays(7)->toDateString()])->count()
            : 0;
        $unsignedDOsCount = $showTukarFaktur
            ? DB::table('delivery_orders')->whereNull('deleted_at')
                ->whereNull('signed_do_path')->whereNotIn('status', ['cancelled'])->count()
            : 0;

        $rows = $this->requestStatusRows()
            ->concat($this->quotationActivityRows())
            ->sortByDesc('created_at')
            ->take(30)
            ->values();

        // Due invoices (hanya untuk role it-admin)
        $dueInvoices = $showTukarFaktur
            ? DB::table('tukar_fakturs')
                ->join('vendors', 'tukar_fakturs.vendor_id', '=', 'vendors.id')
                ->join('companies', 'tukar_fakturs.company_id', '=', 'companies.id')
                ->whereNull('tukar_fakturs.deleted_at')
                ->whereNotIn('tukar_fakturs.status', ['paid', 'cancelled'])
                ->whereBetween('tukar_fakturs.due_date', [$today, now()->addDays(7)->toDateString()])
                ->orderBy('tukar_fakturs.due_date')
                ->limit(8)
                ->get(['tukar_fakturs.id', 'tukar_fakturs.tf_number as invoice_number', 'vendors.name as vendor_name', 'companies.code as company_code', 'tukar_fakturs.due_date'])
                ->map(fn ($row) => array_merge((array) $row, [
                    'days_left' => (int) now()->startOfDay()->diffInDays(Carbon::parse($row->due_date)->startOfDay()),
                ]))
            : collect();

        return Inertia::render('Dashboard', [
            'stats' => [
                'activeRequests' => $activeRequests,
                'pendingReceipts' => $pendingReceipts,
                'dueInvoicesCount' => $dueInvoicesCount,
                'unsignedDOs' => $unsignedDOsCount,
            ],
            'activities' => $rows,
            'dueInvoices' => $dueInvoices,
            'showTukarFaktur' => $showTukarFaktur,
        ]);
    }

    /**
     * Perubahan status request dibaca dari status_histories agar alasan
     * penolakan dan aktor yang mengembalikan selalu ikut tampil.
     */
    private function requestStatusRows()
    {
        return DB::table('status_histories')
            ->join('requests', 'status_histories.model_id', '=', 'requests.id')
            ->leftJoin('users', 'status_histories.changed_by', '=', 'users.id')
            ->leftJoin('users as pic_users', 'requests.pic_id', '=', 'pic_users.id')
            ->leftJoin('vessels', 'requests.vessel_id', '=', 'vessels.id')
            ->leftJoin('customers', 'requests.customer_id', '=', 'customers.id')
            ->where('status_histories.model_type', RequestModel::class)
            ->whereNull('requests.deleted_at')
            ->orderByDesc('status_histories.id')
            ->limit(30)
            ->get([
                'status_histories.id',
                'status_histories.from_status',
                'status_histories.to_status',
                'status_histories.reason',
                'status_histories.created_at',
                'users.name as actor_name',
                'pic_users.name as pic_name',
                'requests.request_number as number',
                'vessels.name as vessel',
                'customers.code as company',
            ])
            ->map(fn ($row) => [
                'id' => 'status-'.$row->id,
                'created_at' => $row->created_at,
                'document_number' => $row->number ?? 'Request #'.$row->id,
                'vessel_name' => $row->vessel ?? '—',
                'company_code' => $row->company ?? '—',
                'pic_name' => $row->pic_name ?? '—',
                'status' => $this->displayStatus($row->from_status, $row->to_status),
                'reason' => $row->reason,
                'actor_name' => $row->actor_name ?? 'Sistem',
            ]);
    }

    /**
     * Status kunci untuk chip dashboard:
     *  - submitted → returned    : approval ditolak, request dikembalikan untuk revisi
     *  - approved  → in_pricing  : persetujuan dibatalkan, kembali ke input harga
     */
    private function displayStatus(?string $from, ?string $to): string
    {
        if ($to === 'in_pricing' && $from === 'approved') {
            return 'unapprove';
        }

        return (string) ($to ?: 'activity');
    }

    private function quotationActivityRows()
    {
        $activities = Activity::query()
            ->with('causer')
            ->where('subject_type', Quotation::class)
            ->latest('created_at')
            ->limit(15)
            ->get();

        $quotationDocs = DB::table('quotations')
            ->leftJoin('requests', 'quotations.request_id', '=', 'requests.id')
            ->leftJoin('vessels', 'requests.vessel_id', '=', 'vessels.id')
            ->leftJoin('customers', 'requests.customer_id', '=', 'customers.id')
            ->leftJoin('users as pic_users', 'requests.pic_id', '=', 'pic_users.id')
            ->whereIn('quotations.id', $activities->pluck('subject_id')->unique())
            ->select('quotations.id', 'quotations.quotation_number as number', 'quotations.status', 'vessels.name as vessel', 'customers.code as company', 'pic_users.name as pic')
            ->get()->keyBy('id');

        return $activities->map(fn ($activity) => [
            'id' => 'quotation-'.$activity->id,
            'created_at' => $activity->created_at,
            'document_number' => $quotationDocs->get($activity->subject_id)?->number ?? 'Quotation #'.$activity->subject_id,
            'vessel_name' => $quotationDocs->get($activity->subject_id)?->vessel ?? '—',
            'company_code' => $quotationDocs->get($activity->subject_id)?->company ?? '—',
            'pic_name' => $quotationDocs->get($activity->subject_id)?->pic ?? '—',
            'status' => (string) ($quotationDocs->get($activity->subject_id)?->status ?? 'activity'),
            'reason' => null,
            'actor_name' => $activity->causer?->name ?? 'Sistem',
        ]);
    }
}
