<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Quotation;
use App\Models\Request as RequestModel;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use Spatie\Activitylog\Models\Activity;

class DashboardController extends Controller
{
    public function __invoke()
    {
        $user = request()->user();
        $dateRange = request()->input('range', 'today'); // today, yesterday, 7days, 30days
        [$startDate, $endDate] = $this->parseDateRange($dateRange);
        
        $showTukarFaktur = $user?->hasRole('it-admin') ?? false;

        // Stats
        $today = now()->toDateString();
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

        $rows = $this->activityRows($startDate, $endDate);
        
        // Audit logs dengan date range
        $auditLogs = $this->auditLogsByDateRange($startDate, $endDate);
        
        // Grafik kinerja karyawan dengan date range
        $employeeStats = $this->employeeStatsByDateRange($startDate, $endDate);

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
            'auditLogs' => $auditLogs,
            'employeeStats' => $employeeStats,
            'dueInvoices' => $dueInvoices,
            'showTukarFaktur' => $showTukarFaktur,
            'dateRange' => $dateRange,
        ]);
    }

    public function exportActivities()
    {
        $range = request()->input('range', 'today');
        [$startDate, $endDate] = $this->parseDateRange($range);
        $rows = $this->activityRows($startDate, $endDate);

        $q = request()->input('q');
        if ($q) {
            $qLower = mb_strtolower(trim((string) $q));
            $rows = $rows->filter(fn ($row) => collect([
                $row['document_number'],
                $row['vessel_name'],
                $row['company_code'],
                $row['pic_name'],
                $row['actor_name'],
                $row['reason'],
                $this->statusLabel($row['status']),
            ])->filter()->some(fn ($v) => str_contains(mb_strtolower((string) $v), $qLower)))->values();
        }

        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Perubahan Status');

        $sheet->mergeCells('A1:J1');
        $sheet->setCellValue('A1', 'Log Perubahan Status');
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14)->getColor()->setARGB('14201C');

        $sheet->mergeCells('A2:J2');
        $meta = 'Diekspor '.now()->format('d/m/Y H:i').' · '.$rows->count().' baris';
        if ($q) {
            $meta .= ' · Filter: "'.trim((string) $q).'"';
        }
        $sheet->setCellValue('A2', $meta);
        $sheet->getStyle('A2')->getFont()->setItalic(true)->setSize(10)->getColor()->setARGB('55645D');

        $headers = ['No', 'Tanggal', 'Jam', 'Dokumen', 'Kapal', 'PT/CV', 'PIC', 'Status', 'Oleh', 'Catatan'];
        $sheet->fromArray($headers, null, 'A4');
        $headerStyle = $sheet->getStyle('A4:J4');
        $headerStyle->getFont()->setBold(true)->getColor()->setARGB('FFFFFF');
        $headerStyle->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('0F5C4D');
        $headerStyle->getAlignment()
            ->setHorizontal(Alignment::HORIZONTAL_CENTER)
            ->setVertical(Alignment::VERTICAL_CENTER);
        $headerStyle->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
        $sheet->getRowDimension(4)->setRowHeight(24);

        $rowIdx = 5;
        foreach ($rows as $i => $row) {
            $dt = Carbon::parse($row['created_at']);
            $data = [
                $i + 1,
                $dt->format('d/m/Y'),
                $dt->format('H:i'),
                $row['document_number'],
                $row['vessel_name'],
                $row['company_code'],
                $row['pic_name'],
                $this->statusLabel($row['status']),
                $row['actor_name'],
                $row['reason'] ?? '—',
            ];
            $sheet->fromArray($data, null, 'A'.$rowIdx);
            $range = 'A'.$rowIdx.':J'.$rowIdx;
            $style = $sheet->getStyle($range);
            $style->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN)
                ->getColor()->setARGB('D5D4CF');
            $style->getAlignment()->setVertical(Alignment::VERTICAL_TOP)->setWrapText(true);
            if ($i % 2 === 1) {
                $style->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('F6F7F5');
            }
            $sheet->getStyle('A'.$rowIdx.':C'.$rowIdx)->getAlignment()
                ->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle('F'.$rowIdx)->getAlignment()
                ->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $rowIdx++;
        }

        $widths = [5, 13, 8, 24, 24, 10, 20, 28, 20, 48];
        foreach ($widths as $i => $w) {
            $col = Coordinate::stringFromColumnIndex($i + 1);
            $sheet->getColumnDimension($col)->setWidth($w);
        }

        $sheet->freezePane('A5');
        if ($rowIdx > 5) {
            $sheet->setAutoFilter('A4:J'.($rowIdx - 1));
        }
        $sheet->getPageSetup()->setOrientation(PageSetup::ORIENTATION_LANDSCAPE);
        $sheet->getPageSetup()->setFitToWidth(1);
        $sheet->getPageSetup()->setFitToHeight(0);

        $writer = IOFactory::createWriter($spreadsheet, 'Xlsx');
        $filename = 'perubahan-status-'.now()->format('Ymd-His').'.xlsx';

        return response()->streamDownload(function () use ($writer) {
            $writer->save('php://output');
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    private function activityRows($startDate, $endDate)
    {
        return $this->requestStatusRows($startDate, $endDate)
            ->concat($this->quotationActivityRows($startDate, $endDate))
            ->sortByDesc('created_at')
            ->take(30)
            ->values();
    }

    private function requestStatusRows($startDate, $endDate)
    {
        return DB::table('status_histories')
            ->join('requests', 'status_histories.model_id', '=', 'requests.id')
            ->leftJoin('users', 'status_histories.changed_by', '=', 'users.id')
            ->leftJoin('users as pic_users', 'requests.pic_id', '=', 'pic_users.id')
            ->leftJoin('vessels', 'requests.vessel_id', '=', 'vessels.id')
            ->leftJoin('customers', 'requests.customer_id', '=', 'customers.id')
            ->where('status_histories.model_type', RequestModel::class)
            ->whereNull('requests.deleted_at')
            ->whereBetween('status_histories.created_at', [$startDate, $endDate])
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

    private function quotationActivityRows($startDate, $endDate)
    {
        $activities = Activity::query()
            ->with('causer')
            ->where('subject_type', Quotation::class)
            ->whereBetween('created_at', [$startDate, $endDate])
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

    private function parseDateRange(string $range): array
    {
        $today = today()->startOfDay();
        return match ($range) {
            'yesterday' => [$today->copy()->subDay()->toDateTimeString(), $today->copy()->subDay()->endOfDay()->toDateTimeString()],
            '7days' => [$today->copy()->subDays(6)->toDateTimeString(), $today->endOfDay()->toDateTimeString()],
            '30days' => [$today->copy()->subDays(29)->toDateTimeString(), $today->endOfDay()->toDateTimeString()],
            default => [$today->toDateTimeString(), $today->endOfDay()->toDateTimeString()], // today
        };
    }

    private function auditLogsByDateRange(string $startDate, string $endDate)
    {
        return AuditLog::with(['user', 'request'])
            ->whereBetween('created_at', [$startDate, $endDate])
            ->latest('created_at')
            ->limit(50)
            ->get()
            ->map(fn ($log) => [
                'id' => $log->id,
                'created_at' => $log->created_at,
                'user_name' => $log->user?->name ?? 'Sistem',
                'action' => $log->action,
                'request_number' => $log->request?->request_number ?? '—',
                'reason' => $log->reason,
                'old_values' => $log->old_values,
                'new_values' => $log->new_values,
            ]);
    }

    private function employeeStatsByDateRange(string $startDate, string $endDate)
    {
        // Audit logs per user
        $auditByUser = AuditLog::whereBetween('created_at', [$startDate, $endDate])
            ->select('user_id')
            ->selectRaw("count(*) as total, sum(case when action like 'status.%' then 1 else 0 end) as status_count")
            ->groupBy('user_id')
            ->get()
            ->keyBy('user_id');

        // Status histories per user
        $statusByUser = DB::table('status_histories')
            ->whereBetween('created_at', [$startDate, $endDate])
            ->select('changed_by as user_id')
            ->selectRaw('count(*) as total')
            ->groupBy('changed_by')
            ->get()
            ->keyBy('user_id');

        $allUserIds = collect(array_unique(array_merge(
            $auditByUser->keys()->toArray(),
            $statusByUser->keys()->toArray()
        )));

        $users = User::whereIn('id', $allUserIds)->get()->keyBy('id');

        return $allUserIds->map(function ($uid) use ($auditByUser, $statusByUser, $users) {
            $audit = $auditByUser->get($uid);
            $status = $statusByUser->get($uid);
            $user = $users->get($uid);

            return [
                'user_id' => $uid,
                'name' => $user?->name ?? 'User #'.$uid,
                'audit_count' => (int) ($audit?->total ?? 0),
                'status_transitions' => (int) ($audit?->status_count ?? 0),
                'status_histories' => (int) ($status?->total ?? 0),
                'total_activities' => (int) ($audit?->total ?? 0) + (int) ($status?->total ?? 0),
            ];
        })->sortByDesc('total_activities')->values();
    }

    private function displayStatus(?string $from, ?string $to): string
    {
        if ($to === 'in_pricing' && $from === 'approved') {
            return 'unapprove';
        }

        return (string) ($to ?: 'activity');
    }

    private function statusLabel(string $key): string
    {
        $labels = [
            'draft' => 'Draft', 'extracting' => 'Ekstraksi PDF', 'needs_review' => 'Perlu Review',
            'in_pricing' => 'Input Harga', 'submitted' => 'Diajukan', 'returned' => 'Dikembalikan (Revisi)',
            'unapprove' => 'Tolak Setuju (Kembali ke Input Harga)', 'approved' => 'Disetujui', 'sent' => 'Dikirim',
            'revision' => 'Revisi', 'rejected' => 'Ditolak', 'in_quotation' => 'Proses Quotation',
            'po_received' => 'PO Diterima', 'complete' => 'Selesai', 'completed' => 'Selesai',
            'cancelled' => 'Dibatalkan', 'scheduled_payment' => 'Terjadwal Bayar', 'paid' => 'Lunas',
            'printed' => 'Dicetak', 'in_progress' => 'Diproses', 'delivered' => 'Terkirim',
            'created' => 'Dibuat', 'updated' => 'Diperbarui', 'deleted' => 'Dihapus',
        ];

        return $labels[$key] ?? $key;
    }
}
