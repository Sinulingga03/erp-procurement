<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;

class LogsController extends Controller
{
    /**
     * Show the complete activity logs page with pagination and filters.
     */
    public function index(Request $request): Response
    {
        $perPage = (int) $request->input('per_page', 25);
        $page = (int) $request->input('page', 1);
        $perPage = in_array($perPage, [10, 25, 50, 100]) ? $perPage : 25;

        // Build filters
        $filters = $this->buildFilters($request);
        $query = AuditLog::with(['user', 'request']);

        // Date range filter
        if ($request->filled('date_from')) {
            $query->whereDate('created_at', '>=', $request->input('date_from'));
        }
        if ($request->filled('date_to')) {
            $query->whereDate('created_at', '<=', $request->input('date_to'));
        }

        // Quick date presets
        if ($request->filled('range')) {
            [$start, $end] = $this->parseDateRange($request->input('range'));
            $query->whereBetween('created_at', [$start, $end]);
        }

        // User filter
        if ($request->filled('user_id')) {
            $query->where('user_id', $request->input('user_id'));
        }

        // Action filter
        if ($request->filled('action')) {
            $query->where('action', 'like', '%'.$request->input('action').'%');
        }

        // Request number filter
        if ($request->filled('request_number')) {
            $query->whereHas('request', function ($q) use ($request) {
                $q->where('request_number', 'like', '%'.$request->input('request_number').'%');
            });
        }

        // Search across action, reason, request_number
        if ($request->filled('search')) {
            $search = $request->input('search');
            $query->where(function ($q) use ($search) {
                $q->where('action', 'like', "%{$search}%")
                    ->orWhere('reason', 'like', "%{$search}%")
                    ->orWhereHas('request', function ($rq) use ($search) {
                        $rq->where('request_number', 'like', "%{$search}%");
                    });
            });
        }

        $total = $query->count();
        $logs = $query->latest('created_at')
            ->paginate($perPage, ['*'], 'page', $page)
            ->withQueryString();

        // Users for filter dropdown
        $users = User::select('id', 'name')
            ->whereHas('auditLogs')
            ->orderBy('name')
            ->get();

        // Distinct actions for filter dropdown
        $actions = AuditLog::select('action')
            ->distinct()
            ->orderBy('action')
            ->pluck('action');

        return Inertia::render('Logs/Index', [
            'logs' => $logs,
            'filters' => array_merge($filters, [
                'per_page' => $perPage,
                'users' => $users,
                'actions' => $actions,
            ]),
        ]);
    }

    /**
     * Export logs to Excel.
     */
    public function export(Request $request)
    {
        // Reuse the same filter logic
        $query = AuditLog::with(['user', 'request']);

        if ($request->filled('date_from')) {
            $query->whereDate('created_at', '>=', $request->input('date_from'));
        }
        if ($request->filled('date_to')) {
            $query->whereDate('created_at', '<=', $request->input('date_to'));
        }
        if ($request->filled('range')) {
            [$start, $end] = $this->parseDateRange($request->input('range'));
            $query->whereBetween('created_at', [$start, $end]);
        }
        if ($request->filled('user_id')) {
            $query->where('user_id', $request->input('user_id'));
        }
        if ($request->filled('action')) {
            $query->where('action', 'like', '%'.$request->input('action').'%');
        }
        if ($request->filled('request_number')) {
            $query->whereHas('request', function ($q) use ($request) {
                $q->where('request_number', 'like', '%'.$request->input('request_number').'%');
            });
        }
        if ($request->filled('search')) {
            $search = $request->input('search');
            $query->where(function ($q) use ($search) {
                $q->where('action', 'like', "%{$search}%")
                    ->orWhere('reason', 'like', "%{$search}%")
                    ->orWhereHas('request', function ($rq) use ($search) {
                        $rq->where('request_number', 'like', "%{$search}%");
                    });
            });
        }

        $logs = $query->latest('created_at')->get();

        // Excel export (reuse PhpSpreadsheet approach from DashboardController)
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Activity Logs');

        $sheet->mergeCells('A1:G1');
        $sheet->setCellValue('A1', 'Activity Logs Export');
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14)->getColor()->setARGB('14201C');

        $sheet->mergeCells('A2:G2');
        $sheet->setCellValue('A2', 'Exported '.now()->format('d/m/Y H:i').' · '.$logs->count().' rows');
        $sheet->getStyle('A2')->getFont()->setItalic(true)->setSize(10)->getColor()->setARGB('55645D');

        $headers = ['No', 'Tanggal', 'Jam', 'User', 'Aksi', 'Request', 'Alasan', 'Old Values', 'New Values'];
        $sheet->fromArray($headers, null, 'A4');
        $headerStyle = $sheet->getStyle('A4:I4');
        $headerStyle->getFont()->setBold(true)->getColor()->setARGB('FFFFFF');
        $headerStyle->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('0F5C4D');
        $headerStyle->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        $row = 5;
        foreach ($logs as $i => $log) {
            $sheet->fromArray([
                $i + 1,
                $log->created_at?->format('d/m/Y') ?? '',
                $log->created_at?->format('H:i:s') ?? '',
                $log->user?->name ?? 'Sistem',
                $log->action,
                $log->request?->request_number ?? '—',
                $log->reason ?? '',
                json_encode($log->old_values, JSON_UNESCAPED_UNICODE),
                json_encode($log->new_values, JSON_UNESCAPED_UNICODE),
            ], null, "A{$row}");
            $row++;
        }

        foreach (range('A', 'I') as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }

        $writer = IOFactory::createWriter($spreadsheet, 'Xlsx');
        $filename = 'activity-logs-'.now()->format('Ymd-His').'.xlsx';

        return response()->streamDownload(function () use ($writer) {
            $writer->save('php://output');
        }, $filename);
    }

    /**
     * Parse date range preset.
     */
    private function parseDateRange(string $range): array
    {
        $today = today()->startOfDay();

        return match ($range) {
            'yesterday' => [$today->copy()->subDay()->toDateTimeString(), $today->copy()->subDay()->endOfDay()->toDateTimeString()],
            '7days' => [$today->copy()->subDays(6)->toDateTimeString(), $today->endOfDay()->toDateTimeString()],
            '30days' => [$today->copy()->subDays(29)->toDateTimeString(), $today->endOfDay()->toDateTimeString()],
            '90days' => [$today->copy()->subDays(89)->toDateTimeString(), $today->endOfDay()->toDateTimeString()],
            default => [$today->toDateTimeString(), $today->endOfDay()->toDateTimeString()],
        };
    }

    /**
     * Build filters array for view.
     */
    private function buildFilters(Request $request): array
    {
        return [
            'search' => $request->input('search', ''),
            'date_from' => $request->input('date_from', ''),
            'date_to' => $request->input('date_to', ''),
            'range' => $request->input('range', ''),
            'user_id' => $request->input('user_id', ''),
            'action' => $request->input('action', ''),
            'request_number' => $request->input('request_number', ''),
        ];
    }
}
