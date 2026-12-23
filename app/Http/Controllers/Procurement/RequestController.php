<?php

namespace App\Http\Controllers\Procurement;

use App\Http\Controllers\Concerns\ClampsPerPage;
use App\Http\Controllers\Controller;
use App\Models\Attachment;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Item;
use App\Models\PriceOption;
use App\Models\Request as RequestModel;
use App\Models\RequestItem;
use App\Models\TaxRate;
use App\Models\Unit;
use App\Models\User;
use App\Models\Vendor;
use App\Models\Vessel;
use App\Services\AuditLogger;
use App\Services\DocumentSequence;
use App\Services\Items\ItemMasterService;
use App\Services\RequestStatusService;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class RequestController extends Controller
{
    use ClampsPerPage;

    public const WORKFLOW_STATUSES = [
        'extracting' => 'Ekstraksi PDF',
        'needs_review' => 'Perlu Review',
        'in_pricing' => 'Input Harga',
        'submitted' => 'Menunggu Approval',
        'returned' => 'Dikembalikan',
        'approved' => 'Disetujui',
        'sent' => 'Terkirim',
        'complete' => 'Selesai',
        'cancelled' => 'Dibatalkan',
    ];

    /**
     * Urutan tampil saat filter "Request saya": perlu review paling atas,
     * selesai & dibatalkan paling bawah.
     */
    private const STATUS_SORT_PRIORITY = [
        'needs_review' => 1,
        'extracting' => 2,
        'in_pricing' => 3,
        'submitted' => 4,
        'returned' => 5,
        'approved' => 6,
        'sent' => 7,
        'complete' => 8,
        'cancelled' => 9,
    ];

    /** SQL korelasi untuk total request (opsi terpilih saja). */
    private const REQUEST_TOTAL_SQL = <<<'SQL'
(select coalesce(sum(ri.quantity * (
        (po.cost_price * (1 + case when requests.extraction_status in ('approved', 'sent', 'complete') then coalesce(requests.markup_pct, 10) else 0 end / 100))
        * (1 - coalesce(po.discount_pct, 0) / 100)
        * (case when po.price_includes_tax = 1 then 1 else (1 + coalesce(tr.rate, 0)) end)
    )), 0)
 from price_options po
 join request_items ri on ri.id = po.request_item_id
 left join tax_rates tr on tr.id = po.tax_rate_id
 where ri.request_id = requests.id
   and po.is_selected = 1)
SQL;

    public function __construct(
        private RequestStatusService $statusService,
        private AuditLogger $auditLogger
    ) {}

    private function isAdmin(User $user): bool
    {
        return $user->hasAnyRole(['super-admin', 'admin-procurement', 'manajemen-purchasing']);
    }

    /**
     * Kandidat PIC: hanya user dengan role manajemen-purchasing atau pic-purchasing.
     * Dipakai filter PIC di index request.
     */
    private function picUsers()
    {
        return User::whereHas('roles', fn ($q) => $q->whereIn('name', ['manajemen-purchasing', 'pic-purchasing']))
            ->orderBy('name')
            ->get(['id', 'name']);
    }

    public function index(Request $request)
    {
        $this->authorize('viewAny', RequestModel::class);
        $user = $request->user();
        $admin = $this->isAdmin($user);

        $isPartial = (bool) $request->header('X-Inertia-Partial-Data');
        $owner = $request->query('owner', 'all');
        if (! in_array($owner, ['mine', 'all'], true)) {
            $owner = 'all';
        }

        $query = RequestModel::query()
            ->select('requests.*')
          // Lampiran langsung (bukan dokumen sumber) — dipakai juga untuk sort lampiran.
            ->selectSub(function ($sub) {
                $sub->from('attachments as a')
                    ->whereRaw('a.attachable_type = ?', [RequestModel::class])
                    ->whereRaw('a.attachable_id = requests.id')
                    ->whereNotIn('a.kind', ['pdf_source', 'excel_source', 'source'])
                    ->selectRaw('1')->limit(1);
            }, 'direct_attachment_exists')
          // Lampiran per opsi harga menempel ke PriceOption (morph), bukan ke Request.
            ->selectSub(function ($sub) {
                $sub->from('price_options as po')
                    ->join('request_items as ri', 'ri.id', '=', 'po.request_item_id')
                    ->join('attachments as a', function ($join) {
                        $join->on('a.attachable_id', '=', 'po.id')
                            ->where('a.attachable_type', '=', PriceOption::class);
                    })
                    ->whereRaw('ri.request_id = requests.id')
                    ->where('a.kind', 'price_option_attachment')
                    ->selectRaw('1')->limit(1);
            }, 'price_option_attachment_exists')
            ->with([
                'customer:id,name,code',
                'company:id,name,code',
                'vessel:id,name,code',
                'pic:id,name',
                // Relasi morph "latest of many" memakai join beralias, jadi kolom harus
                // dikualifikasi (attachments.*) — dan FK morph wajib ikut agar hasil
                // eager-load bisa dicocokkan ke parent.
                'sourceAttachment' => fn ($q) => $q->select([
                    'attachments.id', 'attachments.attachable_id', 'attachments.attachable_type',
                    'attachments.file_name', 'attachments.original_name', 'attachments.mime',
                    'attachments.size', 'attachments.is_private',
                ]),
                // Lampiran terbaru untuk tombol akses cepat di daftar.
                'latestAttachment' => fn ($q) => $q->select([
                    'attachments.id', 'attachments.attachable_id', 'attachments.attachable_type',
                    'attachments.file_name', 'attachments.original_name', 'attachments.mime',
                    'attachments.size', 'attachments.created_at', 'attachments.updated_at',
                ]),
            ])->withCount('items');

        // Filter wewenang approval: hanya request yang total-nya masuk tier user.
        $approval = (string) $request->query('approval', '');
        if (! in_array($approval, ['mine'], true)) {
            $approval = '';
        }
        $approvalTier = $user->approval_tier;
        $approvalThreshold = RequestStatusService::approvalThreshold();
        $isApprover = $approvalTier !== null && $approvalTier !== ''
            && $user->hasAnyRole(RequestStatusService::APPROVER_ROLES);

        // Semua filter dipakai dua kali: query daftar dan agregasi pivot.
        // Dengan begitu pivot menghitung SELURUH hasil filter, bukan hanya halaman aktif.
        $applyFilters = function ($q) use ($request, $user, $owner, $approval, $approvalTier, $approvalThreshold, $isApprover) {
            if ($owner === 'mine') {
                $q->where(function ($qq) use ($user) {
                    $qq->where('requests.pic_id', $user->id)
                        ->orWhereExists(function ($sub) use ($user) {
                            $sub->from('request_items')
                                ->whereRaw('request_items.request_id = requests.id')
                                ->whereNull('request_items.deleted_at')
                                ->where('request_items.pic_id', $user->id);
                        });
                });
            }

            if ($request->filled('search')) {
                $s = $request->search;
                $q->where(fn ($qq) => $qq->where('request_number', 'like', "%{$s}%")
                    ->orWhere('ordered_by', 'like', "%{$s}%")
                    ->orWhereHas('customer', fn ($c) => $c->where('name', 'like', "%{$s}%"))
                    ->orWhereHas('vessel', fn ($c) => $c->where('name', 'like', "%{$s}%")));
            }

            if ($request->filled('status')) {
                $q->where('extraction_status', $request->status);
            }

            if ($request->filled('vessel_id')) {
                $q->where('vessel_id', (int) $request->query('vessel_id'));
            }

            if ($request->filled('pic_id')) {
                $picIdFilter = (int) $request->query('pic_id');
                $q->where(function ($qq) use ($picIdFilter) {
                    $qq->where('requests.pic_id', $picIdFilter)
                        ->orWhereExists(function ($sub) use ($picIdFilter) {
                            $sub->from('request_items')
                                ->whereRaw('request_items.request_id = requests.id')
                                ->whereNull('request_items.deleted_at')
                                ->where('request_items.pic_id', $picIdFilter);
                        });
                });
            }

            // Filter lampiran: only=1 (hanya ada lampiran), only=0 (tanpa lampiran).
            $attachmentOnly = $request->query('has_attachment');
            if ($attachmentOnly === '1') {
                $q->where(function ($qq) {
                    $qq->whereHas('attachments')
                        ->orWhereHas('items.priceOptions.attachments');
                });
            } elseif ($attachmentOnly === '0') {
                $q->whereDoesntHave('attachments')
                    ->whereDoesntHave('items.priceOptions.attachments');
            }

            if ($approval === 'mine' && $isApprover) {
                $q->whereIn('requests.extraction_status', ['submitted', 'approved']);
                match ($approvalTier) {
                    'below_limit' => $q->whereRaw(self::REQUEST_TOTAL_SQL.' < ?', [$approvalThreshold]),
                    'above_limit' => $q->whereRaw(self::REQUEST_TOTAL_SQL.' >= ?', [$approvalThreshold]),
                    'none' => $q->whereRaw('1 = 0'),
                    default => null,
                };
            }

            return $q;
        };

        $applyFilters($query);

        $perPage = $this->perPage($request, 15);

        // Pivot PIC: hitung request per PIC atas seluruh hasil filter.
        // Setiap request dihitung sekali per PIC yang punya item; item tanpa PIC pakai requests.pic_id.
        // Request tanpa item sama sekali & tanpa requests.pic_id -> bucket "Tanpa PIC".
        $pivotBase = $applyFilters(RequestModel::query());
        $filteredIds = $pivotBase->select('requests.id');

        // Satu baris per (request, PIC): item tanpa PIC memakai requests.pic_id,
        // request tanpa item tetap muncul satu baris (item_count 0).
        $picAssignments = DB::table('requests')
            ->whereIn('requests.id', $filteredIds)
            ->leftJoin('request_items', function ($j) {
                $j->on('request_items.request_id', '=', 'requests.id')
                    ->whereNull('request_items.deleted_at');
            })
            ->selectRaw('requests.id as request_id, coalesce(request_items.pic_id, requests.pic_id) as pic_id, count(request_items.id) as item_count')
            ->groupBy('requests.id', DB::raw('coalesce(request_items.pic_id, requests.pic_id)'));

        $picPivot = DB::table($picAssignments, 'pa')
            ->leftJoin('users', 'users.id', '=', 'pa.pic_id')
            ->selectRaw('users.id as pic_id, users.name as pic_name, count(distinct pa.request_id) as request_count, sum(pa.item_count) as item_count')
            ->groupBy('users.id', 'users.name')
            ->orderByDesc('request_count')
            ->get()
            ->map(fn ($row) => [
                'id' => (int) ($row->pic_id ?? 0),
                'name' => $row->pic_name ?? 'Tanpa PIC',
                'requests' => (int) $row->request_count,
                'items' => (int) $row->item_count,
            ])
            ->values()
            ->all();

        // Status breakdown per PIC: hitung request per (PIC, extraction_status).
        // Request tanpa item (item_count=0) tetap dihitung via requests.pic_id.
        $statusBreakdown = DB::table($picAssignments, 'pa')
            ->join('requests', 'requests.id', '=', 'pa.request_id')
            ->selectRaw('coalesce(pa.pic_id, requests.pic_id) as pic_id, requests.extraction_status as status, count(distinct pa.request_id) as request_count')
            ->groupBy(DB::raw('coalesce(pa.pic_id, requests.pic_id)'), 'requests.extraction_status')
            ->get()
            ->groupBy('pic_id')
            ->map(fn ($rows) => $rows->mapWithKeys(fn ($r) => [$r->status => (int) $r->request_count])->all())
            ->all();

        // Merge status breakdown into picPivot
        foreach ($picPivot as &$p) {
            $pid = $p['id'] === 0 ? null : $p['id'];
            $p['statuses'] = $statusBreakdown[$pid] ?? [];
        }
        unset($p);

        // Totals untuk footer pivot (distinct requests + item count).
        $picPivotTotals = [
            'requests' => $applyFilters(RequestModel::query())->count(),
            'items' => (int) $applyFilters(RequestModel::query())
                ->leftJoin('request_items', function ($j) {
                    $j->on('request_items.request_id', '=', 'requests.id')
                        ->whereNull('request_items.deleted_at');
                })
                ->count('request_items.id'),
        ];

        // Urutkan berdasarkan lampiran terbaru dibuat/diubah.
        $sort = (string) $request->query('sort', '');
        if (in_array($sort, ['latest_attachment', 'oldest_attachment'], true)) {
            $dir = $sort === 'latest_attachment' ? 'desc' : 'asc';
            // Gabungkan waktu lampiran langsung dan lampiran opsi harga. Derived table
            // tidak boleh mereferensikan kolom query luar, jadi pakai CASE + skalar.
            $directMax = '(select max(a.updated_at) from attachments a
                where a.attachable_type = ? and a.attachable_id = requests.id)';
            $poMax = '(select max(a.updated_at) from attachments a
                join price_options po on po.id = a.attachable_id and a.attachable_type = ?
                join request_items ri on ri.id = po.request_item_id
                where ri.request_id = requests.id)';
            $query->orderByRaw(
                "case when coalesce($directMax, '1970-01-01') >= coalesce($poMax, '1970-01-01')
                      then coalesce($directMax, '1970-01-01')
                      else coalesce($poMax, '1970-01-01') end {$dir}",
                [RequestModel::class, PriceOption::class, RequestModel::class, PriceOption::class]
            );
        }

        if ($owner === 'mine') {
            $workflowOrder = implode(',', array_map(
                fn ($status) => "'{$status}'",
                array_keys(self::STATUS_SORT_PRIORITY),
            ));
            $query->orderByRaw("FIELD(extraction_status, {$workflowOrder})");
        }

        $paginator = $query->orderByDesc('request_date')
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();

        // Ambil lampiran opsi harga terbaru sekaligus untuk seluruh halaman,
        // bukan menjalankan satu query per request.
        $fallbackLatestByRequest = [];
        $fallbackRequestIds = $paginator->getCollection()
            ->filter(fn (RequestModel $req) => ! $req->latestAttachment && $req->price_option_attachment_exists)
            ->modelKeys();
        if ($fallbackRequestIds !== []) {
            $fallbackRows = Attachment::query()
                ->select('attachments.*', 'request_items.request_id as fallback_request_id')
                ->join('price_options', function ($join) {
                    $join->on('price_options.id', '=', 'attachments.attachable_id')
                        ->where('attachments.attachable_type', '=', PriceOption::class);
                })
                ->join('request_items', 'request_items.id', '=', 'price_options.request_item_id')
                ->whereIn('request_items.request_id', $fallbackRequestIds)
                ->where('attachments.kind', 'price_option_attachment')
                ->orderByDesc('attachments.updated_at')
                ->orderByDesc('attachments.id')
                ->get();
            // Baris pertama per request = lampiran terbaru (updated_at desc).
            foreach ($fallbackRows as $attachment) {
                $fallbackLatestByRequest[$attachment->fallback_request_id] ??= $attachment;
            }
        }

        // Tambahkan aksi yang tersedia per baris untuk UI
        // PIC penerima delegasi item (pic_id item berbeda dari PIC request) — satu query per halaman.
        $delegatedPicsByRequest = [];
        $picBreakdownByRequest = [];
        $pageRequestIds = $paginator->getCollection()->modelKeys();
        if ($pageRequestIds !== []) {
            $delegatedRows = DB::table('request_items')
                ->join('requests', 'requests.id', '=', 'request_items.request_id')
                ->join('users', 'users.id', '=', 'request_items.pic_id')
                ->whereIn('request_items.request_id', $pageRequestIds)
                ->whereColumn('request_items.pic_id', '!=', 'requests.pic_id')
                ->select('request_items.request_id', 'users.id as pic_id', 'users.name as pic_name')
                ->distinct()
                ->orderBy('users.name')
                ->get();
            foreach ($delegatedRows as $row) {
                $delegatedPicsByRequest[$row->request_id][] = [
                    'id' => (int) $row->pic_id,
                    'name' => $row->pic_name,
                ];
            }

            // Rincian item per PIC (termasuk PIC pemilik request) untuk pivot akurat.
            $picRows = DB::table('request_items')
                ->join('requests', 'requests.id', '=', 'request_items.request_id')
                ->join('users', 'users.id', '=', DB::raw('coalesce(request_items.pic_id, requests.pic_id)'))
                ->whereIn('request_items.request_id', $pageRequestIds)
                ->selectRaw('request_items.request_id, users.id as pic_id, users.name as pic_name, count(*) as items')
                ->groupBy('request_items.request_id', 'users.id', 'users.name')
                ->orderBy('users.name')
                ->get();
            foreach ($picRows as $row) {
                $picBreakdownByRequest[$row->request_id][] = [
                    'id' => (int) $row->pic_id,
                    'name' => $row->pic_name,
                    'items' => (int) $row->items,
                ];
            }
        }

        $paginator->getCollection()->transform(function (RequestModel $req) use ($user, $fallbackLatestByRequest, $delegatedPicsByRequest, $picBreakdownByRequest) {
            $req->setAttribute('delegated_pics', $delegatedPicsByRequest[$req->id] ?? []);
            $req->setAttribute('pic_breakdown', $picBreakdownByRequest[$req->id] ?? []);
            $req->setAttribute('available_actions', $this->statusService::allowedActions($req, $user));
            $req->setAttribute('request_total', $req->calculateTotal());
            // Penanda boolean: 1 = punya lampiran, 0 = tanpa lampiran.
            $req->setAttribute(
                'has_attachment',
                ($req->direct_attachment_exists || $req->price_option_attachment_exists) ? 1 : 0
            );
            $latest = $req->latestAttachment;
            $latestUrlOptionId = null;
            if (! $latest && $req->price_option_attachment_exists) {
                // Use pre-fetched batch
                $latest = $fallbackLatestByRequest[$req->id] ?? null;
                $latestUrlOptionId = $latest?->attachable_id;
            }
            $req->setAttribute('latest_attachment', $latest ? [
                'id' => $latest->id,
                'name' => $latest->original_name ?: $latest->file_name,
                'mime' => $latest->mime,
                'size' => $latest->size,
                'created_at' => optional($latest->created_at)->toIso8601String(),
                'updated_at' => optional($latest->updated_at)->toIso8601String(),
                'url' => $latestUrlOptionId
                    ? route('requests.price-options.attachments.show', [$req->id, $latestUrlOptionId, $latest->id])
                    : route('requests.attachments.show', [$req->id, $latest->id]),
            ] : null);
            $req->setAttribute('can', [
                'update' => $user->can('update', $req),
                'delete' => $user->can('delete', $req),
                'change_owner' => $user->can('changeOwner', $req),
                'change_number' => $user->hasRole('super-admin'),
                'transition' => $user->can('transition', [$req, 'price']),
            ]);

            return $req;
        });

        return Inertia::render('Procurement/Requests/Index', [
            'items' => $paginator,
            'picPivot' => $picPivot,
            'picPivotTotals' => $picPivotTotals,
            'taxRates' => TaxRate::where('active', true)
                ->orderBy('rate')->get(['id', 'name', 'rate']),
            'currencies' => \App\Models\Currency::where('is_active', true)
                ->orderBy('sort_order')->orderBy('code')->get(['id', 'code', 'name', 'symbol']),
            'filters' => [
                'search' => $request->query('search', ''),
                'status' => $request->query('status', ''),
                'owner' => $owner,
                'per_page' => $perPage,
                'vessel_id' => $request->query('vessel_id', ''),
                'pic_id' => $request->query('pic_id', ''),
                'has_attachment' => $request->query('has_attachment', ''),
                'sort' => $request->query('sort', ''),
                'approval' => $approval,
            ],
            'statuses' => collect(self::WORKFLOW_STATUSES)
                ->map(fn ($label, $value) => ['value' => $value, 'label' => $label])
                ->values(),
            // Filter di atas tabel butuh pics & vessels sejak paint pertama.
            // Kalau lazy, kolom filter muncul setelah reload -> layout shift besar.
            // Jadi kirim eager pada load awal, lazy pada reload parsial berikutnya.
            'pics' => $admin
                ? ($isPartial ? Inertia::lazy(fn () => $this->picUsers())
                              : $this->picUsers())
                : [],
            'can' => [
                'create' => $user->can('create', RequestModel::class),
                'see_all' => true,
                'change_owner' => $admin,
            ],
            'counts' => $this->statusCounts($user, $owner),
            'myCounts' => $this->statusCounts($user, 'mine'),
            'approval_threshold' => RequestStatusService::approvalThreshold(),
            'user_approval_tier' => $user->approval_tier,
            'is_approver' => $isApprover,
            // Master data dikirim lazy: tidak ikut pada setiap pencarian/pagination.
            'customers' => Inertia::lazy(fn () => Customer::where('is_active', true)->get(['id', 'name', 'code'])),
            'companies' => Inertia::lazy(fn () => Company::where('is_active', true)->orderBy('name')->get(['id', 'name', 'code'])),
            'vessels' => $isPartial
                ? Inertia::lazy(fn () => Vessel::where('is_active', true)->orderBy('name')->get(['id', 'name', 'code', 'customer_id']))
                : Vessel::where('is_active', true)->orderBy('name')->get(['id', 'name', 'code', 'customer_id']),
            'masterItems' => Inertia::lazy(fn () => Item::where('is_active', true)->get(['id', 'name', 'code', 'unit_id'])),
            'units' => Inertia::lazy(fn () => Unit::orderBy('name')->get(['id', 'name', 'code'])),
            'vendors' => Inertia::lazy(fn () => Vendor::where('is_active', true)->get(['id', 'name'])),
        ]);
    }

    public function detail(RequestModel $request)
    {
        $this->authorize('view', $request);

        $request->load([
            'customer', 'vessel', 'pic',
            'items' => fn ($q) => $q->orderBy('line_no')->orderByRaw('COALESCE(sub_line, "")')
                ->with(['item.unit', 'unit', 'pic:id,name', 'priceOptions.vendor', 'priceOptions.taxRate', 'priceOptions.attachments', 'remarks.column']),
            'remarkColumns',
        ]);

        return response()->json([
            'request' => [
                'id' => $request->id,
                'version' => $request->version,
                'markup_pct' => $request->markup_pct,
                'pics' => $this->picUsers(),
                'can_delegate' => auth()->user()->can('changeOwner', $request),
                'items' => $request->items->map(function ($item) use ($request) {
                    return [
                        'id' => $item->id,
                        'line_no' => $item->line_no,
                        'sub_line' => $item->sub_line,
                        'name_raw' => $item->name_raw,
                        'item_id' => $item->item_id,
                        'pic_id' => $item->pic_id,
                        'pic' => $item->pic ? [
                            'id' => $item->pic->id,
                            'name' => $item->pic->name,
                        ] : null,
                        'item' => $item->item ? [
                            'id' => $item->item->id,
                            'name' => $item->item->name,
                            'code' => $item->item->code,
                            'unit' => $item->item->unit ? [
                                'id' => $item->item->unit->id,
                                'name' => $item->item->unit->name,
                                'code' => $item->item->unit->code,
                            ] : null,
                        ] : null,
                        'unit' => $item->unit ? [
                            'id' => $item->unit->id,
                            'name' => $item->unit->name,
                            'code' => $item->unit->code,
                        ] : null,
                        'quantity' => $item->quantity,
                        'spec' => $item->spec,
                        'availability' => $item->availability,
                        'lead_time' => $item->lead_time,
                        'lead_time_unit' => $item->lead_time_unit ?: 'hari',
                        'needs_review' => $item->needs_review,
                        'price_options' => $item->priceOptions->map(function ($opt) use ($request) {
                            return [
                                'id' => $opt->id,
                                'request_item_id' => $opt->request_item_id,
                                'kind' => $opt->kind,
                                'label' => $opt->label,
                                'vendor_id' => $opt->vendor_id,
                                'vendor' => $opt->vendor ? ['id' => $opt->vendor->id, 'name' => $opt->vendor->name] : null,
                                'brand' => $opt->brand,
                                'availability' => $opt->availability,
                                'cost_price' => $opt->cost_price,
                                'currency_code' => $opt->currency_code,
                                'exchange_rate' => $opt->exchange_rate,
                                'foreign_price' => $opt->foreign_price,
                                'price_includes_tax' => $opt->price_includes_tax,
                                'tax_rate_id' => $opt->tax_rate_id,
                                'discount_pct' => (float) ($opt->discount_pct ?? 0),
                                'tax' => $opt->taxRate ? [
                                    'id' => $opt->taxRate->id,
                                    'name' => $opt->taxRate->name,
                                    'rate' => (float) $opt->taxRate->rate,
                                ] : null,
                                'lead_time_days' => $opt->lead_time_days,
                                'lead_time_unit' => $opt->lead_time_unit ?: 'hari',
                                'valid_until' => $opt->valid_until,
                                'note' => $opt->note,
                                'is_selected' => $opt->is_selected,
                                'attachments' => $opt->attachments->map(fn ($att) => [
                                    'id' => $att->id,
                                    'name' => $att->original_name ?: $att->file_name,
                                    'extension' => strtolower((string) ($att->file_type ?: pathinfo($att->file_path, PATHINFO_EXTENSION))),
                                    'size' => (int) $att->size,
                                    'mime' => $att->mime,
                                    'is_image' => in_array(strtolower((string) ($att->file_type ?: pathinfo($att->file_path, PATHINFO_EXTENSION))), ['jpg', 'jpeg'], true),
                                    'url' => route('requests.price-options.attachments.show', [$request->id, $opt->id, $att->id]),
                                    'delete_url' => route('requests.price-options.attachments.destroy', [$request->id, $opt->id, $att->id]),
                                ])->values()->all(),
                            ];
                        }),
                        'remarks' => $item->remarks->map(function ($r) {
                            return [
                                'id' => $r->id,
                                'column_id' => $r->column_id,
                                'value' => $r->value,
                                'print_on_quotation' => (bool) $r->print_on_quotation,
                                'column' => $r->column ? [
                                    'id' => $r->column->id,
                                    'label' => $r->column->label,
                                    'print_on_quotation' => $r->column->print_on_quotation,
                                ] : null,
                            ];
                        }),
                    ];
                }),
                'remark_columns' => $request->remarkColumns->map(function ($c) {
                    return ['id' => $c->id, 'label' => $c->label, 'print_on_quotation' => $c->print_on_quotation];
                }),
                'attachments' => $request->attachments()
                    ->where('kind', 'user_attachment')
                    ->orderByDesc('id')
                    ->get(['id', 'file_name', 'file_type', 'original_name', 'mime', 'size', 'created_at'])
                    ->map(fn ($a) => [
                        'id' => $a->id,
                        'name' => $a->original_name ?: $a->file_name,
                        'extension' => strtolower($a->file_type ?: pathinfo($a->file_path, PATHINFO_EXTENSION)),
                        'mime' => $a->mime,
                        'size' => $a->size,
                        'url' => route('requests.attachments.show', [$request->id, $a->id]),
                        'uploaded_at' => optional($a->created_at)->toIso8601String(),
                    ])->values()->all(),
            ],
        ]);
    }

    private function statusCounts(User $user, string $owner): array
    {
        $q = RequestModel::query();
        if ($owner === 'mine') {
            $q->where(function ($qq) use ($user) {
                $qq->where('requests.pic_id', $user->id)
                    ->orWhereExists(function ($sub) use ($user) {
                        $sub->from('request_items')
                            ->whereRaw('request_items.request_id = requests.id')
                            ->whereNull('request_items.deleted_at')
                            ->where('request_items.pic_id', $user->id);
                    });
            });
        }

        $rows = $q->selectRaw('extraction_status, count(*) as total')
            ->groupBy('extraction_status')
            ->pluck('total', 'extraction_status')
            ->all();

        $counts = ['all' => array_sum($rows)];
        foreach (array_keys(self::WORKFLOW_STATUSES) as $status) {
            $counts[$status] = (int) ($rows[$status] ?? 0);
        }

        return $counts;
    }

    public function create(Request $httpRequest)
    {
        $this->authorize('create', RequestModel::class);
        $user = $httpRequest->user();

        return Inertia::render('Procurement/Requests/Create', [
            'customers' => Customer::where('is_active', true)->get(['id', 'name', 'code']),
            'vessels' => Vessel::where('is_active', true)->get(['id', 'name', 'code', 'customer_id']),
            'items' => Item::where('is_active', true)->get(['id', 'name', 'code', 'unit_id']),
            'vendors' => Vendor::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'pics' => $this->isAdmin($user) ? $this->picUsers() : [],
            'isAdmin' => $this->isAdmin($user),
        ]);
    }

    /** Master data ringkas untuk modal di halaman daftar (dimuat lazy dari klien). */
    public function masterData(Request $httpRequest)
    {
        $user = $httpRequest->user();

        return response()->json([
            'customers' => Customer::where('is_active', true)->get(['id', 'name', 'code']),
            'vessels' => Vessel::where('is_active', true)->get(['id', 'name', 'code', 'customer_id']),
            'masterItems' => Item::where('is_active', true)->get(['id', 'name', 'code', 'unit_id']),
            'units' => Unit::orderBy('name')->get(['id', 'name', 'code']),
            'vendors' => Vendor::where('is_active', true)->get(['id', 'name']),
            'pics' => $this->isAdmin($user) ? $this->picUsers() : [],
        ]);
    }

    /** Pencarian item master (dasar smart auto-fill). */
    public function searchItems(Request $httpRequest)
    {
        $q = trim((string) $httpRequest->get('q', ''));

        $items = Item::where('is_active', true)
            ->when($q !== '', fn ($query) => $query->where(function ($sub) use ($q) {
                $sub->where('name', 'like', "%{$q}%")
                    ->orWhere('code', 'like', "%{$q}%");
            }))
            ->orderBy('name')
            ->limit(min(max((int) $httpRequest->get('limit', 20), 1), 50))
            ->get(['id', 'name', 'code', 'unit_id']);

        return response()->json(['data' => $items]);
    }

    /** Pencarian vendor master (dasar autocomplete & anti-typo). */
    public function searchVendors(Request $httpRequest)
    {
        $q = trim((string) $httpRequest->get('q', ''));
        $normalizedQ = preg_replace('/\s+/', ' ', str_replace(['.', ','], ' ', mb_strtolower($q))) ?? '';
        $tokens = array_values(array_filter(explode(' ', trim($normalizedQ)), fn (string $t) => $t !== ''));

        $vendors = Vendor::where('is_active', true)
            ->when($q !== '', function ($query) use ($q, $tokens) {
                $query->where(function ($sub) use ($q, $tokens) {
                    $sub->where('name', 'like', "%{$q}%")
                        ->orWhere('code', 'like', "%{$q}%");
                    if (! empty($tokens)) {
                        $sub->orWhere(function ($tokenQuery) use ($tokens) {
                            foreach ($tokens as $token) {
                                $tokenQuery->whereRaw('LOWER(name) LIKE ?', ["%{$token}%"]);
                            }
                        });
                    }
                });
            })
            ->orderBy('name')
            ->limit(min(max((int) $httpRequest->get('limit', 20), 1), 50))
            ->get(['id', 'name', 'code']);

        return response()->json(['data' => $vendors]);
    }

    /** Referensi harga: semua opsi harga dari PR lain (PIC sama/berbeda).
     *
     * Urutkan berdasarkan skor kemiripan nama item (90-100% paling atas),
     * lalu status approved, lalu terbaru. Mendukung filter `q` untuk mencari
     * nama barang, vendor, brand, atau nomor PR.
     */
    public function priceSuggestions(Request $httpRequest)
    {
        $itemId = $httpRequest->filled('item_id') ? (int) $httpRequest->get('item_id') : null;
        $rawName = trim((string) $httpRequest->get('name_raw', ''));
        $excludeRequestId = $httpRequest->filled('exclude_request_id') ? (int) $httpRequest->get('exclude_request_id') : null;
        $q = trim((string) $httpRequest->get('q', ''));
        $limit = min(max((int) $httpRequest->get('limit', 9), 1), 9);

        $normalize = static function (string $val): string {
            $s = mb_strtolower(trim($val));
            $s = preg_replace('/\s+/', ' ', $s) ?? $s;

            return trim($s);
        };

        $currentNormalized = $rawName !== '' ? $normalize($rawName) : '';
        $currentItemName = $currentNormalized;
        if ($itemId) {
            $master = Item::find($itemId);
            if ($master) {
                $currentItemName = $normalize($master->name);
            }
        }

        $candidatesQuery = PriceOption::query()
            ->whereHas('requestItem', function ($riq) use ($excludeRequestId) {
                $riq->whereHas('request', function ($rq) use ($excludeRequestId) {
                    $rq->whereNull('deleted_at')
                        ->where('extraction_status', '!=', 'cancelled');
                    if ($excludeRequestId) {
                        $rq->where('id', '!=', $excludeRequestId);
                    }
                });
            });

        if ($q !== '') {
            $like = "%{$q}%";
            $candidatesQuery->whereHas('requestItem', function ($riq) use ($like) {
                $riq->where(function ($sub) use ($like) {
                    $sub->where('name_raw', 'like', $like)
                        ->orWhereHas('item', fn ($iq) => $iq->where('name', 'like', $like))
                        ->orWhereHas('request', fn ($rq) => $rq->where('request_number', 'like', $like));
                })
                    ->orWhereHas('vendor', fn ($vq) => $vq->where('name', 'like', $like))
                    ->orWhere('label', 'like', $like)
                    ->orWhere('brand', 'like', $like);
            });
        }

        $candidates = $candidatesQuery
            ->with([
                'vendor:id,name',
                'taxRate:id,name,rate',
                'requestItem:id,request_id,item_id,name_raw,pic_id',
                'requestItem.item:id,name',
                'requestItem.remarks:id,request_item_id,column_id,value,print_on_quotation',
                'requestItem.remarks.column:id,label,print_on_quotation',
                'requestItem.request:id,request_number,request_date,extraction_status,pic_id',
                'requestItem.request.pic:id,name',
            ])
            ->orderByDesc('id')
            ->limit(300)
            ->get();

        $currentUserId = $httpRequest->user()?->id;
        $currentRequestPicId = $httpRequest->filled('current_pic_id') ? (int) $httpRequest->get('current_pic_id') : null;
        $approvedStatuses = ['approved', 'sent', 'complete'];

        $ranked = [];
        foreach ($candidates as $opt) {
            $reqItem = $opt->requestItem;
            $req = $reqItem?->request;
            if (! $reqItem || ! $req) {
                continue;
            }

            $candidateName = $normalize((string) ($reqItem->item?->name ?? $reqItem->name_raw));

            // Similarity score: item_id exact = 100; name exact = 100; else similar_text percentage.
            if ($itemId && (int) $reqItem->item_id === $itemId) {
                $similarity = 100;
            } elseif ($currentItemName !== '' && $candidateName !== '') {
                $len = max(mb_strlen($currentItemName), mb_strlen($candidateName));
                if ($len > 0) {
                    similar_text($currentItemName, $candidateName, $pct);
                    $similarity = (int) round($pct);
                } else {
                    $similarity = 0;
                }
                if ($currentItemName === $candidateName) {
                    $similarity = 100;
                }
            } else {
                $similarity = 0;
            }

            $isApproved = $opt->is_selected && in_array($req->extraction_status, $approvedStatuses, true);
            $isOtherPic = $currentUserId !== null && (int) $req->pic_id !== (int) $currentUserId;
            $isOwnPic = $currentRequestPicId !== null && (int) $req->pic_id === (int) $currentRequestPicId;

            $vendorName = $opt->vendor?->name ?: $opt->label;
            $itemName = $reqItem->item?->name ?: $reqItem->name_raw;
            $printedRemark = collect($reqItem->remarks)
                ->filter(fn ($r) => (bool) $r->print_on_quotation && (bool) $r->column?->print_on_quotation)
                ->map(fn ($r) => trim((string) $r->value))
                ->filter(fn (string $val) => $val !== '')
                ->implode(' | ');

            $dedupeKey = implode('|', [
                mb_strtolower(trim((string) $vendorName)),
                (string) ((float) $opt->cost_price),
                mb_strtolower(trim((string) ($opt->brand ?? ''))),
                $candidateName,
            ]);

            $ranked[] = [
                'similarity' => $similarity,
                'is_approved' => $isApproved,
                'is_other_pic' => $isOtherPic,
                'is_own_pic' => $isOwnPic,
                'request_pic_id' => $req->pic_id,
                'id' => $opt->id,
                'dedupe' => $dedupeKey,
                'kind' => $opt->kind ?? 'vendor',
                'vendor_id' => $opt->vendor_id,
                'vendor_name' => $vendorName,
                'item_name' => $itemName,
                'printed_remark' => $printedRemark !== '' ? $printedRemark : null,
                'label' => $opt->label,
                'brand' => $opt->brand,
                'cost_price' => (float) $opt->cost_price,
                'price_includes_tax' => (bool) $opt->price_includes_tax,
                'tax_rate_id' => $opt->tax_rate_id,
                'discount_pct' => (float) ($opt->discount_pct ?? 0),
                'tax_rate_name' => $opt->taxRate?->name,
                'availability' => $opt->availability ?: 'ready',
                'lead_time_days' => $opt->lead_time_days,
                'lead_time_unit' => $opt->lead_time_unit ?: 'hari',
                'pic_name' => $req->pic?->name,
                'request_number' => $req->request_number,
                'request_date' => $req->request_date?->format('Y-m-d'),
            ];
        }

        usort($ranked, function (array $a, array $b) {
            // 1. similarity descending (90-100 first)
            if ($a['similarity'] !== $b['similarity']) {
                return $b['similarity'] <=> $a['similarity'];
            }
            // 2. own PIC first (same PIC as current request)
            if ($a['is_own_pic'] !== $b['is_own_pic']) {
                return $b['is_own_pic'] <=> $a['is_own_pic'];
            }
            // 3. approved first
            if ($a['is_approved'] !== $b['is_approved']) {
                return $b['is_approved'] <=> $a['is_approved'];
            }
            // 4. other PIC next
            if ($a['is_other_pic'] !== $b['is_other_pic']) {
                return $b['is_other_pic'] <=> $a['is_other_pic'];
            }

            // 5. newest
            return $b['id'] <=> $a['id'];
        });

        $unique = [];
        $seen = [];
        foreach ($ranked as $row) {
            if (isset($seen[$row['dedupe']])) {
                continue;
            }
            $seen[$row['dedupe']] = true;
            unset($row['dedupe']);
            $unique[] = $row;
            if (count($unique) >= $limit) {
                break;
            }
        }

        return response()->json(['data' => $unique]);
    }

    public function store(Request $request)
    {
        $this->authorize('create', RequestModel::class);

        $v = $request->validate([
            'customer_id' => 'required|exists:customers,id',
            'vessel_id' => 'nullable|exists:vessels,id',
            'pic_id' => 'nullable|exists:users,id',
            'request_date' => 'required|date',
            'ordered_by' => 'nullable|string|max:255',
            'notes' => 'nullable|string',
            'items' => 'required|array|min:1',
            'items.*.item_id' => 'required|exists:items,id',
            'items.*.quantity' => 'required|numeric|min:0.01',
            'items.*.unit_id' => 'nullable|exists:units,id',
            'items.*.spec' => 'nullable|string|max:500',
            'items.*.notes' => 'nullable|string',
            'items.*.vendor_id' => 'nullable|exists:vendors,id',
            'items.*.unit_price' => 'nullable|numeric|min:0',
        ]);

        // Non-admin tidak boleh membuat request atas nama PIC lain.
        $picId = $this->isAdmin($request->user())
            ? (int) ($v['pic_id'] ?? $request->user()->id)
            : (int) $request->user()->id;

        try {
            $model = DB::transaction(function () use ($v, $picId) {
                $year = now()->year;
                $seq = DocumentSequence::next('request', (string) $year);
                $no = sprintf('REQ-%s-%04d', $year, $seq);

                $model = RequestModel::create([
                    'request_number' => $no,
                    'customer_id' => $v['customer_id'],
                    'vessel_id' => $v['vessel_id'] ?? null,
                    'pic_id' => $picId,
                    'request_date' => $v['request_date'],
                    'status' => 'draft',
                    'extraction_status' => 'in_pricing',
                    'ordered_by' => $v['ordered_by'] ?? null,
                    'notes' => $v['notes'] ?? null,
                ]);

                foreach (array_values($v['items']) as $i => $item) {
                    $created = $model->items()->create([
                        'item_id' => $item['item_id'],
                        'unit_id' => $item['unit_id'] ?? null,
                        'line_no' => $i + 1,
                        'quantity' => $item['quantity'],
                        'spec' => $item['spec'] ?? null,
                        'notes' => $item['notes'] ?? null,
                    ]);

                    $price = (float) ($item['unit_price'] ?? 0);
                    $vendorId = $item['vendor_id'] ?? null;

                    if ($price > 0 || $vendorId) {
                        $vendorName = $vendorId
                            ? optional(Vendor::find($vendorId))->name
                            : null;

                        $created->priceOptions()->create([
                            'kind' => 'vendor',
                            'label' => $vendorName ?: 'Harga manual',
                            'vendor_id' => $vendorId ?: null,
                            'cost_price' => $price,
                            'price_includes_tax' => false,
                            'source' => 'manual',
                            'is_selected' => true,
                            'created_by' => auth()->id(),
                        ]);
                    }
                }

                return $model;
            });
        } catch (QueryException $e) {
            if ((int) $e->getCode() === 23000) {
                throw ValidationException::withMessages([
                    'request_number' => 'Nomor request sudah dipakai untuk pelanggan ini. Coba lagi.',
                ]);
            }
            throw $e;
        }

        return redirect()->route('requests.index')
            ->with('success', "Request {$model->request_number} berhasil dibuat.");
    }

    public function show(Request $httpRequest, RequestModel $request)
    {
        $this->authorize('view', $request);

        $request->load([
            'customer:id,name,code',
            'vessel:id,name,code',
            'pic:id,name',
            'items' => fn ($q) => $q->orderBy('line_no')->orderByRaw('COALESCE(sub_line, "")')
                ->select('id', 'request_id', 'line_no', 'sub_line', 'name_raw', 'item_id', 'unit_id', 'quantity', 'spec', 'pic_id', 'needs_review', 'availability', 'lead_time', 'lead_time_unit')
                ->with([
                    'item:id,name,code,unit_id',
                    'item.unit:id,name,code',
                    'unit:id,name,code',
                    'pic:id,name',
                    'priceOptions' => fn ($p) => $p->select('id', 'request_item_id', 'kind', 'label', 'vendor_id', 'brand', 'availability', 'cost_price', 'currency_code', 'exchange_rate', 'foreign_price', 'price_includes_tax', 'tax_rate_id', 'discount_pct', 'lead_time_days', 'lead_time_unit', 'valid_until', 'note', 'is_selected')->with('taxRate:id,name,rate'),
                    'remarks',
                ]),
            'quotations' => fn ($q) => $q->select('id', 'request_id', 'quotation_number', 'status', 'current_revision')
                ->with('currentRevision:id,quotation_id,total'),
            'statusHistories:id,model_type,model_id,from_status,to_status,changed_by,reason,created_at',
            'statusHistories.changedBy:id,name',
        ]);

        $quotations = $request->quotations->map(fn ($q) => $q->only([
            'id', 'request_id', 'quotation_number', 'status',
        ]) + [
            'total_amount' => $q->currentRevision->first()?->total ?? 0,
        ]);

        $attachments = $request->attachments()
            ->where('kind', 'user_attachment')
            ->orderByDesc('id')
            ->get(['id', 'file_path', 'file_name', 'file_type', 'original_name', 'mime', 'size', 'created_at'])
            ->map(fn ($a) => [
                'id' => $a->id,
                'name' => $a->original_name ?: $a->file_name,
                'mime' => $a->mime,
                'extension' => strtolower($a->file_type ?: pathinfo($a->file_path, PATHINFO_EXTENSION)),
                'size' => $a->size,
                'url' => route('requests.attachments.show', [$request->id, $a->id]),
                'uploaded_at' => optional($a->created_at)->toIso8601String(),
            ])->values()->all();

        return Inertia::render('Procurement/Requests/Show', [
            'request' => $request->only([
                'id', 'request_number', 'customer_id', 'vessel_id', 'pic_id', 'request_date',
                'ordered_by', 'notes', 'status', 'extraction_status', 'version', 'created_at', 'updated_at',
                'number_source', 'number_confidence', 'number_needs_confirmation', 'number_conflict_note',
            ]) + [
                'customer' => $request->customer,
                'vessel' => $request->vessel,
                'pic' => $request->pic,
                'items' => $request->items,
                'quotations' => $quotations,
                'status_histories' => $request->statusHistories,
                'attachments' => $attachments,
            ],
            'sourcePdf' => $request->sourceAttachment ? [
                'name' => $request->sourceAttachment->original_name,
                'size' => $request->sourceAttachment->size,
                'url' => route('requests.source-pdf', $request),
            ] : null,
            'canManageAttachments' => $httpRequest->user()->can('update', $request),
            'canChangeNumber' => $httpRequest->user()->hasRole('super-admin'),
        ]);
    }

    public function edit(RequestModel $request)
    {
        $this->authorize('update', $request);
        $request->load(['items.item', 'items.priceOptions' => fn ($q) => $q->where('is_selected', true)->with('vendor')]);

        return Inertia::render('Procurement/Requests/Edit', [
            'request' => $request,
            'customers' => Customer::where('is_active', true)->get(['id', 'name', 'code']),
            'vessels' => Vessel::where('is_active', true)->get(['id', 'name', 'code', 'customer_id']),
            'items' => Item::where('is_active', true)->with('unit')->get(['id', 'name', 'code', 'unit_id']),
            'vendors' => Vendor::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'pics' => $this->picUsers(),
        ]);
    }

    public function update(Request $httpRequest, RequestModel $request)
    {
        $this->authorize('update', $request);
        $this->assertEditable($request);

        // pic_id sengaja tidak divalidasi: pengalihan PIC hanya lewat changeOwner (admin).
        $v = $httpRequest->validate([
            'customer_id' => 'required|exists:customers,id',
            'vessel_id' => 'nullable|exists:vessels,id',
            'request_date' => 'required|date',
            'ordered_by' => 'nullable|string|max:255',
            'notes' => 'nullable|string',
            'version' => 'required|integer',
            'items' => 'sometimes|array',
            'items.*.id' => 'nullable|integer',
            'items.*.item_id' => 'nullable|exists:items,id',
            'items.*.quantity' => 'nullable|numeric|min:0.0001',
            'items.*.notes' => 'nullable|string',
            'items.*.vendor_id' => 'nullable|exists:vendors,id',
            'items.*.unit_price' => 'nullable|numeric|min:0',
        ]);

        $version = (int) $v['version'];
        unset($v['version']);
        $itemRows = $v['items'] ?? null;
        unset($v['items']);
        if (isset($v['request_date'])) {
            $v['request_date'] = Carbon::parse($v['request_date'])->toDateString();
        }

        $old = $request->only(['customer_id', 'vessel_id', 'request_date', 'ordered_by', 'notes']);
        $this->atomicUpdate($request, $version, $v);

        if (is_array($itemRows)) {
            DB::transaction(function () use ($request, $itemRows) {
                foreach ($itemRows as $row) {
                    if (empty($row['id'])) {
                        continue;
                    }

                    $item = $request->items()->whereKey($row['id'])->first();
                    if (! $item) {
                        continue;
                    }

                    if (isset($row['quantity']) && $row['quantity'] !== null) {
                        $item->quantity = $row['quantity'];
                    }
                    if (array_key_exists('notes', $row)) {
                        $item->notes = $row['notes'];
                    }
                    $item->save();

                    $vendorId = $row['vendor_id'] ?? null;
                    $price = isset($row['unit_price']) ? (float) $row['unit_price'] : null;

                    if (! $vendorId && ($price === null || $price <= 0)) {
                        continue;
                    }

                    if ($item->item_id === null) {
                        throw ValidationException::withMessages([
                            'items.*.unit_price' => 'Item #'.$item->line_no.' belum di-map ke master. Link item terlebih dahulu sebelum input harga.',
                        ]);
                    }

                    $vendorName = $vendorId ? optional(Vendor::find($vendorId))->name : null;
                    $option = $item->priceOptions()->where('is_selected', true)->first();

                    if ($option) {
                        if ($vendorId) {
                            $option->vendor_id = $vendorId;
                            $option->label = $vendorName ?: 'Harga manual';
                        }
                        if ($price !== null && $price > 0) {
                            $option->cost_price = $price;
                        }
                        $option->save();
                    } else {
                        $item->priceOptions()->create([
                            'kind' => 'vendor',
                            'label' => $vendorName ?: 'Harga manual',
                            'vendor_id' => $vendorId ?: null,
                            'cost_price' => $price ?? 0,
                            'price_includes_tax' => false,
                            'source' => 'manual',
                            'is_selected' => true,
                            'created_by' => auth()->id(),
                        ]);
                    }
                }
            });
        }

        $this->auditLogger->record(
            'request.header.updated',
            $request,
            $request,
            $old,
            $request->fresh()->only(['customer_id', 'vessel_id', 'request_date', 'ordered_by', 'notes']),
            null
        );

        return redirect()->route('requests.index')->with('success', 'Request diperbarui.');
    }

    public function destroy(Request $httpRequest, RequestModel $request)
    {
        $this->authorize('delete', $request);

        $v = $httpRequest->validate([
            'reason' => 'required|string|max:500',
        ]);

        // Satu jalur pembatalan: service mencatat status_histories + audit.
        // Request yang sudah dibatalkan (atau sudah final lain) tidak perlu
        // transisi — transisi dari status final ditolak oleh service.
        $alreadyCancelled = $request->extraction_status === 'cancelled';

        if (! $alreadyCancelled) {
            if (RequestStatusService::isTerminal($request->extraction_status)) {
                $request->deleted_reason = $v['reason'];
                $request->deleted_by = $httpRequest->user()->id;
                $request->save();
            } else {
                $this->statusService->transition($request, 'cancelled', $httpRequest->user(), $v['reason']);
            }
        }

        $request->delete(); // soft delete

        $this->auditLogger->record(
            'request.deleted',
            $request,
            $request,
            ['request_number' => $request->request_number],
            ['deleted_reason' => $v['reason'], 'already_cancelled' => $alreadyCancelled],
            $v['reason']
        );

        return redirect()->route('requests.index')->with(
            'success',
            $alreadyCancelled ? 'Request dihapus.' : 'Request dibatalkan dan dihapus.'
        );
    }

    public function storeAttachment(Request $httpRequest, RequestModel $request)
    {
        $this->authorize('update', $request);
        $this->assertEditable($request);

        $validated = $httpRequest->validate([
            'files' => ['required', 'array', 'min:1', 'max:10'],
            'files.*' => ['required', 'file', 'max:20480', 'mimes:pdf,xls,xlsx,jpg,jpeg'],
        ]);

        $saved = [];
        try {
            foreach ($validated['files'] as $file) {
                $path = $file->store('request-attachments/'.$request->id, 'local');
                $extension = strtolower($file->getClientOriginalExtension());
                $attachment = $request->attachments()->create([
                    'file_name' => basename($path),
                    'file_path' => $path,
                    'file_type' => $extension,
                    'kind' => 'user_attachment',
                    'original_name' => $file->getClientOriginalName(),
                    'mime' => $file->getMimeType(),
                    'size' => $file->getSize(),
                    'sha256' => hash_file('sha256', $file->getRealPath()),
                    'is_private' => true,
                    'uploaded_by' => $httpRequest->user()->id,
                ]);
                $saved[] = $attachment;
            }
        } catch (\Throwable $e) {
            foreach ($saved as $attachment) {
                $attachment->delete();
                Storage::disk('local')->delete($attachment->file_path);
            }
            throw $e;
        }

        return back()->with('success', count($saved).' lampiran berhasil diunggah.');
    }

    public function showAttachment(RequestModel $request, Attachment $attachment)
    {
        $this->authorize('view', $request);
        abort_unless(
            $attachment->attachable_type === RequestModel::class
            && (int) $attachment->attachable_id === (int) $request->id
            && $attachment->kind === 'user_attachment',
            404
        );

        $path = $attachment->absolutePath();
        abort_unless($path && is_file($path), 404, 'File tidak ditemukan.');

        $safeName = preg_replace('/[^\\pL\\pN\\-_. ]+/u', '_', (string) $attachment->original_name) ?: 'lampiran';

        return response()->download($path, substr($safeName, 0, 150), [
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function destroyAttachment(Request $httpRequest, RequestModel $request, Attachment $attachment)
    {
        $this->authorize('update', $request);
        abort_unless(
            $attachment->attachable_type === RequestModel::class
            && (int) $attachment->attachable_id === (int) $request->id
            && $attachment->kind === 'user_attachment',
            404
        );

        $path = $attachment->file_path;
        $disk = $attachment->resolvedDisk();
        $attachment->delete();
        if ($disk) {
            Storage::disk($disk)->delete($path);
        }

        return back()->with('success', 'Lampiran dihapus.');
    }

    public function updateHeader(Request $httpRequest, RequestModel $request)
    {
        $this->authorize('update', $request);
        $this->assertEditable($request);

        $v = $httpRequest->validate([
            'customer_id' => 'sometimes|required|exists:customers,id',
            'company_id' => 'sometimes|nullable|exists:companies,id',
            'vessel_id' => 'nullable|exists:vessels,id',
            'vessel_name_custom' => 'nullable|string|max:255',
            'request_date' => 'sometimes|required|date',
            'ordered_by' => 'nullable|string|max:255',
            'notes' => 'nullable|string',
            'markup_pct' => 'nullable|numeric|min:0|max:1000',
            'version' => 'required|integer',
        ]);

        $version = (int) $v['version'];
        $old = $request->only(['customer_id', 'company_id', 'vessel_id', 'vessel_name_custom', 'request_date', 'ordered_by', 'notes', 'markup_pct']);
        unset($v['version']);
        if (! in_array($request->extraction_status, ['approved', 'sent', 'complete'], true)) {
            unset($v['markup_pct']);
        }
        if (isset($v['request_date'])) {
            $v['request_date'] = Carbon::parse($v['request_date'])->toDateString();
        }

        // Kapal harus milik pelanggan yang dipakai. Inline edit pelanggan tidak
        // mengirim vessel_id, jadi kapal lama otomatis dilepas agar tidak
        // tersimpan pasangan pelanggan-kapal yang tidak valid.
        $customerId = (int) ($v['customer_id'] ?? $request->customer_id);
        $vesselId = array_key_exists('vessel_id', $v) ? $v['vessel_id'] : null;
        if (array_key_exists('vessel_id', $v) && $vesselId) {
            $belongs = Vessel::whereKey($vesselId)->where('customer_id', $customerId)->exists();
            if (! $belongs) {
                throw ValidationException::withMessages([
                    'vessel_id' => 'Kapal tidak terdaftar pada pelanggan yang dipilih.',
                ]);
            }
            $v['vessel_name_custom'] = null;
        } elseif (! array_key_exists('vessel_id', $v) && isset($v['customer_id'])) {
            $currentVessel = $request->vessel_id
                ? Vessel::find($request->vessel_id)
                : null;
            if ($currentVessel && (int) $currentVessel->customer_id !== (int) $v['customer_id']) {
                $v['vessel_id'] = null;
            }
        }

        $this->atomicUpdate($request, $version, $v);

        $this->auditLogger->record(
            'request.header.updated',
            $request,
            $request,
            $old,
            $request->fresh()->only(['customer_id', 'company_id', 'vessel_id', 'vessel_name_custom', 'request_date', 'ordered_by', 'notes', 'markup_pct']),
            null
        );

        return back()->with('success', 'Header request diperbarui.');
    }

    /**
     * Ganti nomor request — khusus super-admin (otoritas penuh), berlaku pada
     * semua status termasuk approved/returned/cancelled.
     */
    public function updateRequestNumber(Request $httpRequest, RequestModel $request)
    {
        abort_unless($httpRequest->user()?->hasRole('super-admin'), 403, 'Hanya super-admin yang dapat mengganti nomor request.');

        $v = $httpRequest->validate([
            'request_number' => 'required|string|max:100',
            'reason' => 'nullable|string|max:500',
        ]);

        $newNumber = trim($v['request_number']);
        $oldNumber = $request->request_number;

        if ($newNumber === $oldNumber) {
            return back()->with('success', 'Nomor request tidak berubah.');
        }

        $duplicate = RequestModel::withTrashed()
            ->where('customer_id', $request->customer_id)
            ->where('request_number', $newNumber)
            ->where('id', '<>', $request->id)
            ->exists();

        if ($duplicate) {
            throw ValidationException::withMessages([
                'request_number' => "Nomor {$newNumber} sudah dipakai pelanggan ini.",
            ]);
        }

        $request->request_number = $newNumber;
        $request->number_source = 'manual';
        $request->number_needs_confirmation = false;
        $request->number_conflict_note = null;
        $request->version = (int) $request->version + 1;
        $request->save();

        $this->auditLogger->record(
            'request.number.updated',
            $request,
            $request,
            ['request_number' => $oldNumber],
            ['request_number' => $newNumber],
            $v['reason'] ?? null
        );

        return back()->with('success', "Nomor request diubah dari {$oldNumber} menjadi {$newNumber}.");
    }

    public function storeItem(Request $httpRequest, RequestModel $request)
    {
        $this->authorize('update', $request);
        $this->assertEditable($request);

        $v = $httpRequest->validate([
            'item_id' => 'nullable|exists:items,id',
            'name_raw' => 'nullable|string|max:500|required_without:item_id',
            'spec' => 'nullable|string|max:500',
            'unit_id' => 'nullable|exists:units,id',
            'quantity' => 'required|numeric|min:0.0001',
            'notes' => 'nullable|string',
            'availability' => 'nullable|string|in:ready,indent',
            'lead_time' => 'nullable|integer|min:0|max:3650',
            'lead_time_unit' => 'nullable|string|in:hari,minggu,bulan',
            'create_item' => 'nullable|boolean',
            'line_no' => 'nullable|integer|min:1',
            'sub_line' => 'nullable|string|max:10',
            'version' => 'required|integer',
        ]);

        $version = (int) $v['version'];
        unset($v['version'], $v['create_item']);

        // Setiap baris baru wajib tertaut master Item: nama dicocokkan (persis,
        // alias, atau mirip) atau dibuatkan nomor item baru. Tanpa ini baris
        // input manual tertinggal tanpa item_id dan hilang dari laporan master.
        if (empty($v['item_id'])) {
            $mapped = $this->autoMapToMaster(
                $v['name_raw'] ?? null,
                $v['unit_id'] ?? null,
                $v['spec'] ?? null,
            );
            $v['item_id'] = $mapped['item_id'];
            $v['unit_id'] = $mapped['unit_id'];
        }

        $item = DB::transaction(function () use ($request, $v, $version) {
            $locked = RequestModel::whereKey($request->id)->lockForUpdate()->firstOrFail();
            if ((int) $locked->version !== $version) {
                throw ValidationException::withMessages([
                    'version' => 'Data sudah diperbarui pengguna lain. Muat ulang halaman.',
                ]);
            }

            // Nomor baris: pakai kiriman (untuk sub-item 16.A/16.B atau override manual)
            // atau cari gap (nomor yang loncat/terhapus) dulu sebelum lanjut ke nomor terakhir.
            $lineNo = ! empty($v['line_no'])
                ? (int) $v['line_no']
                : $this->findNextLineNo($locked);
            $subLine = isset($v['sub_line']) && $v['sub_line'] !== '' ? strtoupper((string) $v['sub_line']) : null;

            $created = $locked->items()->create([
                'item_id' => $v['item_id'] ?? null,
                'name_raw' => $v['name_raw'] ?? null,
                'spec' => $v['spec'] ?? null,
                'unit_id' => $v['unit_id'] ?? null,
                'quantity' => $v['quantity'],
                'notes' => $v['notes'] ?? null,
                'availability' => $v['availability'] ?? null,
                'lead_time' => ($v['availability'] ?? null) === 'indent' ? ($v['lead_time'] ?? null) : null,
                'lead_time_unit' => ($v['availability'] ?? null) === 'indent' ? ($v['lead_time_unit'] ?? 'hari') : 'hari',
                'line_no' => $lineNo,
                'sub_line' => $subLine,
                'pic_id' => $v['pic_id'] ?? null,
                'needs_review' => empty($v['item_id']),
            ]);

            $locked->version = $locked->version + 1;
            $locked->save();
            $request->setRawAttributes($locked->getAttributes(), true);

            return $created;
        });

        $this->auditLogger->record(
            'request.item.created',
            $request,
            $item,
            [],
            $item->only(['item_id', 'name_raw', 'spec', 'unit_id', 'quantity', 'line_no']),
            null
        );

        return back()->with('success', 'Item ditambahkan.');
    }

    /**
     * Pecah satu baris item menjadi sub-item (16 → 16.A, 16.B, ...).
     * Baris asli otomatis diberi sub_line "A" bila belum punya, lalu dibuat salinan
     * dengan sub_line berikutnya agar bisa diberi harga sendiri.
     */
    public function splitItem(Request $httpRequest, RequestModel $request, RequestItem $item)
    {
        $this->authorize('update', $request);
        $this->assertEditable($request);
        abort_unless($item->request_id === $request->id, 404);

        $v = $httpRequest->validate(['version' => 'required|integer']);
        $version = (int) $v['version'];

        $created = DB::transaction(function () use ($request, $item, $version) {
            $locked = RequestModel::whereKey($request->id)->lockForUpdate()->firstOrFail();
            if ((int) $locked->version !== $version) {
                throw ValidationException::withMessages([
                    'version' => 'Data sudah diperbarui pengguna lain. Muat ulang halaman.',
                ]);
            }

            $siblings = $locked->items()
                ->where('line_no', $item->line_no)
                ->orderByRaw('COALESCE(sub_line, "")')
                ->get();

            // Baris asli jadi "A" bila belum punya sub_line.
            $justAssignedA = false;
            if ($siblings->count() === 1 && blank($item->sub_line)) {
                $item->update(['sub_line' => 'A']);
                $justAssignedA = true;
            }

            $letters = $siblings
                ->pluck('sub_line')
                ->filter()
                ->map(fn ($s) => strtoupper((string) $s))
                ->filter(fn ($s) => preg_match('/^[A-Z]$/', $s) === 1)
                ->map(fn ($s) => ord($s) - 64)
                ->all();

            // Pastikan parent dan salinan split tertaut ke master Item.
            $itemId = $item->item_id;
            $unitId = $item->unit_id;
            if (! $itemId) {
                $mapped = $this->autoMapToMaster($item->name_raw, $unitId, $item->spec);
                if ($mapped['item_id']) {
                    $itemId = $mapped['item_id'];
                    $unitId = $mapped['unit_id'];
                    $item->update(['item_id' => $itemId, 'unit_id' => $unitId, 'needs_review' => false]);
                }
            }

            // Kalau baru assign "A" ke item asli, next = B (2), bukan A (1) lagi
            $next = $justAssignedA ? 2 : ($letters ? max($letters) + 1 : 1);

            $copy = $locked->items()->create([
                'item_id' => $itemId,
                'name_raw' => $item->name_raw,
                'spec' => $item->spec,
                'unit_id' => $item->unit_id,
                'quantity' => $item->quantity,
                'notes' => $item->notes,
                'availability' => $item->availability,
                'lead_time' => $item->lead_time,
                'lead_time_unit' => $item->lead_time_unit ?: 'hari',
                'pic_id' => $item->pic_id,
                'line_no' => $item->line_no,
                'sub_line' => chr(64 + $next),
                'needs_review' => $item->needs_review,
            ]);

            $locked->version = $locked->version + 1;
            $locked->save();
            $request->setRawAttributes($locked->getAttributes(), true);

            return $copy;
        });

        $this->auditLogger->record(
            'request.item.split',
            $request,
            $created,
            [],
            $created->only(['item_id', 'name_raw', 'line_no', 'sub_line', 'quantity']),
            null
        );

        return response()->json([
            'ok' => true,
            'version' => (int) $request->version,
            'item' => $created->only(['id', 'line_no', 'sub_line', 'name_raw', 'item_id', 'quantity', 'unit_id', 'spec', 'availability', 'lead_time', 'lead_time_unit', 'pic_id']),
            'message' => 'Sub-item '.$created->line_no.'.'.$created->sub_line.' ditambahkan.',
        ]);
    }

    /**
     * Reset sub-nomor satu baris menjadi nomor tunggal (16.A, 16.B → 16).
     * Hanya berlaku untuk line_no yang bersangkutan, bukan seluruh request.
     * Baris yang dipertahankan: satu-satunya yang punya opsi harga; bila tidak ada,
     * baris pertama. Sub-item lain dihapus (soft delete) agar tidak ada data harga hilang.
     */
    public function unsplitItem(Request $httpRequest, RequestModel $request, RequestItem $item)
    {
        $this->authorize('update', $request);
        $this->assertEditable($request);
        abort_unless($item->request_id === $request->id, 404);

        $v = $httpRequest->validate(['version' => 'required|integer']);
        $version = (int) $v['version'];
        $lineNo = (int) $item->line_no;
        $removedIds = [];

        DB::transaction(function () use ($request, $version, $lineNo, $httpRequest, &$removedIds) {
            $locked = RequestModel::whereKey($request->id)->lockForUpdate()->firstOrFail();
            if ((int) $locked->version !== $version) {
                throw ValidationException::withMessages([
                    'version' => 'Data sudah diperbarui pengguna lain. Muat ulang halaman.',
                ]);
            }

            $siblings = $locked->items()
                ->where('line_no', $lineNo)
                ->orderByRaw('COALESCE(sub_line, "")')
                ->get();

            $withOptions = $siblings->filter(fn ($row) => $row->priceOptions()->exists());
            if ($withOptions->count() > 1) {
                throw ValidationException::withMessages([
                    'item' => 'Beberapa sub-item pada nomor '.$lineNo.' punya opsi harga sendiri. Hapus dulu sub-item yang tidak dipakai, lalu reset.',
                ]);
            }

            $keep = $withOptions->first() ?? $siblings->first();

            foreach ($siblings as $row) {
                if ($row->id === $keep->id) {
                    continue;
                }
                $row->deleted_reason = 'Reset sub-nomor '.$lineNo;
                $row->deleted_by = $httpRequest->user()->id;
                $row->save();
                $row->delete();
                $removedIds[] = $row->id;
            }

            $keep->update(['sub_line' => null]);

            $locked->version = $locked->version + 1;
            $locked->save();
            $request->setRawAttributes($locked->getAttributes(), true);
        });

        $this->auditLogger->record(
            'request.item.unsplit',
            $request,
            $item,
            ['sub_line' => $item->sub_line],
            ['line_no' => $lineNo, 'removed_item_ids' => $removedIds],
            'Reset sub-nomor '.$lineNo
        );

        return response()->json([
            'ok' => true,
            'version' => (int) $request->version,
            'removed' => count($removedIds),
            'message' => 'Sub-nomor '.$lineNo.' direset menjadi '.$lineNo.'.',
        ]);
    }

    public function updateItem(Request $httpRequest, RequestModel $request, RequestItem $item)
    {
        $this->authorize('update', $request);
        $this->assertEditable($request);
        abort_unless($item->request_id === $request->id, 404);

        $v = $httpRequest->validate([
            'item_id' => 'nullable|exists:items,id',
            'pic_id' => 'nullable|exists:users,id',
            'name_raw' => 'nullable|string|max:500',
            'spec' => 'nullable|string|max:500',
            'unit_id' => 'nullable|exists:units,id',
            'quantity' => 'sometimes|required|numeric|min:0.0001',
            'notes' => 'nullable|string',
            'availability' => 'nullable|string|in:ready,indent',
            'lead_time' => 'nullable|max:100',
            'lead_time_unit' => 'nullable|string|in:hari,minggu,bulan',
            'create_item' => 'nullable|boolean',
            'line_no' => 'nullable|integer|min:1',
            'sub_line' => 'nullable|string|max:10',
            'version' => 'required|integer',
        ]);

        $version = (int) $v['version'];
        $old = $item->only(['item_id', 'name_raw', 'spec', 'unit_id', 'quantity', 'notes', 'availability', 'lead_time', 'lead_time_unit', 'line_no', 'sub_line']);
        unset($v['version']);

        $itemIdBefore = $item->item_id;

        if (array_key_exists('item_id', $v) && $v['item_id']) {
            $v['needs_review'] = false;
        }

        // Edit nama item per baris bersifat independen: baris yang diedit saja
        // yang pindah/tertaut ke master baru. Nama master lama TIDAK diubah agar
        // baris lain (di request ini maupun request lain) tidak ikut berubah.
        $createdMasterItem = null;
        if (array_key_exists('name_raw', $v)) {
            $newName = trim((string) ($v['name_raw'] ?? ''));
            if ($newName !== '') {
                $currentName = $itemIdBefore
                    ? (string) Item::whereKey($itemIdBefore)->value('name')
                    : trim((string) ($item->name_raw ?? ''));

                if ($newName !== $currentName) {
                    $mapped = $this->autoMapToMaster(
                        $newName,
                        $v['unit_id'] ?? $item->unit_id,
                        $v['spec'] ?? $item->spec,
                        exactOnly: true  // Inline edit: 100% match saja, beda 1 huruf = master baru
                    );
                    if ($mapped['item_id']) {
                        $v['item_id'] = $mapped['item_id'];
                        $v['needs_review'] = false;
                        $createdMasterItem = Item::with('unit')->find($mapped['item_id']);
                    } else {
                        // Mapping gagal: lepas tautan agar nama baris tetap berubah
                        // tanpa menyentuh master lama.
                        $v['item_id'] = null;
                        $v['needs_review'] = true;
                    }
                }
            }
        }

        $effectiveAvailability = $v['availability'] ?? $item->availability;
        if ($effectiveAvailability !== 'indent') {
            $v['lead_time'] = null;
            $v['lead_time_unit'] = 'hari';
        } elseif (! array_key_exists('lead_time_unit', $v)) {
            $v['lead_time_unit'] = $item->lead_time_unit ?: 'hari';
        }

        if (array_key_exists('lead_time', $v) && $v['lead_time'] !== null) {
            $v['lead_time'] = (string) $v['lead_time'];
        }

        DB::transaction(function () use ($request, $item, $v, $version) {
            $locked = RequestModel::whereKey($request->id)->lockForUpdate()->firstOrFail();
            if ((int) $locked->version !== $version) {
                throw ValidationException::withMessages([
                    'version' => 'Data sudah diperbarui pengguna lain. Muat ulang halaman.',
                ]);
            }

            $item->update($v);

            $locked->version = $locked->version + 1;
            $locked->save();
            $request->setRawAttributes($locked->getAttributes(), true);
        });

        $freshItem = $item->fresh();

        $this->auditLogger->record(
            'request.item.updated',
            $request,
            $item,
            $old,
            $freshItem->only(['item_id', 'name_raw', 'spec', 'unit_id', 'quantity', 'notes', 'availability', 'lead_time', 'lead_time_unit']),
            null
        );

        if ($httpRequest->wantsJson()) {
            $resp = [
                'ok' => true,
                'version' => (int) $request->version,
                'message' => 'Item diperbarui.',
            ];
            if ($createdMasterItem) {
                $resp['created_item'] = [
                    'id' => $createdMasterItem->id,
                    'code' => $createdMasterItem->code,
                    'name' => $createdMasterItem->name,
                    'unit_id' => $createdMasterItem->unit_id,
                    'unit' => $createdMasterItem->unit ? ['id' => $createdMasterItem->unit->id, 'name' => $createdMasterItem->unit->name, 'code' => $createdMasterItem->unit->code] : null,
                ];
            }
            if (array_key_exists('name_raw', $v) && $freshItem->item_id) {
                $resp['item'] = [
                    'id' => $freshItem->item_id,
                    'code' => $freshItem->item->code ?? null,
                    'name' => $freshItem->item->name ?? $freshItem->name_raw,
                    'unit_id' => $freshItem->item->unit_id ?? null,
                    'unit' => $freshItem->item->unit ? ['id' => $freshItem->item->unit->id, 'name' => $freshItem->item->unit->name, 'code' => $freshItem->item->unit->code] : null,
                ];
            }

            return response()->json($resp);
        }

        return back()->with('success', 'Item diperbarui.');
    }

    public function destroyItem(Request $httpRequest, RequestModel $request, RequestItem $item)
    {
        $this->authorize('update', $request);
        $this->assertEditable($request);
        abort_unless($item->request_id === $request->id, 404);

        $v = $httpRequest->validate([
            'version' => 'required|integer',
            'reason' => 'required|string|max:500',
        ]);

        $version = (int) $v['version'];
        $old = $item->only(['item_id', 'name_raw', 'spec', 'unit_id', 'quantity']);

        DB::transaction(function () use ($request, $item, $v, $version, $httpRequest) {
            $locked = RequestModel::whereKey($request->id)->lockForUpdate()->firstOrFail();
            if ((int) $locked->version !== $version) {
                throw ValidationException::withMessages([
                    'version' => 'Data sudah diperbarui pengguna lain. Muat ulang halaman.',
                ]);
            }

            $item->deleted_reason = $v['reason'];
            $item->deleted_by = $httpRequest->user()->id;
            $item->save();
            $item->delete(); // soft delete

            $locked->version = $locked->version + 1;
            $locked->save();
            $request->setRawAttributes($locked->getAttributes(), true);
        });

        $this->auditLogger->record(
            'request.item.deleted',
            $request,
            $item,
            $old,
            ['deleted_reason' => $v['reason']],
            $v['reason']
        );

        return back()->with('success', 'Item dihapus.');
    }

    public function transition(Request $httpRequest, RequestModel $request)
    {
        $v = $httpRequest->validate([
            'action' => 'required|in:price,submit,approve,return,send,complete,cancel,unapprove,uncancel',
            'reason' => 'nullable|string|max:500',
            'version' => 'nullable|integer',
        ]);

        abort_unless($httpRequest->user()->can('transition', [$request, $v['action']]), 403);

        $target = RequestStatusService::MATRIX[$v['action']]['to'] ?? null;
        $clientVersion = isset($v['version']) ? (int) $v['version'] : null;

        DB::transaction(function () use ($request, $v, $target, $clientVersion, $httpRequest) {
            $locked = RequestModel::whereKey($request->id)->lockForUpdate()->firstOrFail();

            if ($clientVersion !== null && (int) $locked->version !== $clientVersion) {
                throw ValidationException::withMessages([
                    'version' => 'Data sudah diperbarui pengguna lain. Muat ulang halaman.',
                ]);
            }

            $this->statusService->transition($locked, $target, $httpRequest->user(), $v['reason'] ?? null, $v['action']);

            $request->setRawAttributes($locked->getAttributes(), true);
        });

        $request->refresh();

        return back()->with('success', 'Status request diperbarui menjadi '.self::WORKFLOW_STATUSES[$request->extraction_status].'.');
    }

    public function changeOwner(Request $httpRequest, RequestModel $request)
    {
        $this->authorize('changeOwner', $request);

        $v = $httpRequest->validate(['pic_id' => 'required|exists:users,id']);

        $old = ['pic_id' => $request->pic_id];
        $request->pic_id = $v['pic_id'];
        $request->version = (int) $request->version + 1;
        $request->save();

        $this->auditLogger->record(
            'request.pic_changed',
            $request,
            $request,
            $old,
            ['pic_id' => $v['pic_id']],
            null
        );

        return back()->with('success', 'PIC request diperbarui.');
    }

    public function bulkAssignItemPic(Request $httpRequest, RequestModel $request)
    {
        $this->authorize('changeOwner', $request);
        $this->assertEditable($request);

        $v = $httpRequest->validate([
            'pic_id' => 'required|exists:users,id',
            'line_from' => 'required|integer|min:1',
            'line_to' => 'required|integer|min:1',
            'version' => 'required|integer',
        ]);

        abort_if($v['line_from'] > $v['line_to'], 422, 'Line awal tidak boleh lebih besar dari line akhir.');

        $version = (int) $v['version'];
        $picId = (int) $v['pic_id'];
        $lineFrom = (int) $v['line_from'];
        $lineTo = (int) $v['line_to'];

        $affected = 0;

        DB::transaction(function () use ($request, $version, $picId, $lineFrom, $lineTo, &$affected) {
            $locked = RequestModel::whereKey($request->id)->lockForUpdate()->firstOrFail();
            if ((int) $locked->version !== $version) {
                throw ValidationException::withMessages([
                    'version' => 'Data sudah diperbarui pengguna lain. Muat ulang halaman.',
                ]);
            }

            $affected = RequestItem::where('request_id', $request->id)
                ->whereBetween('line_no', [$lineFrom, $lineTo])
                ->update(['pic_id' => $picId]);

            $locked->version = $locked->version + 1;
            $locked->save();
            $request->setRawAttributes($locked->getAttributes(), true);
        });

        $pic = User::find($picId);

        $this->auditLogger->record(
            'request.items.pic_assigned',
            $request,
            $request,
            ['line_from' => $lineFrom, 'line_to' => $lineTo],
            ['pic_id' => $picId, 'pic_name' => $pic?->name],
            "PIC {$pic?->name} ditugaskan untuk baris {$lineFrom}–{$lineTo}."
        );

        if ($httpRequest->wantsJson()) {
            return response()->json([
                'ok' => true,
                'version' => (int) $request->version,
                'message' => "PIC ditugaskan ke {$affected} item (baris {$lineFrom}–{$lineTo}).",
            ]);
        }

        return back()->with('success', "PIC ditugaskan ke {$affected} item.");
    }

    private function assertEditable(RequestModel $request): void
    {
        $user = auth()->user();
        // Super-admin: akses penuh tanpa batasan status.
        if ($user && $user->hasRole('super-admin')) {
            return;
        }
        $isManagement = $user && $user->hasAnyRole(['admin-procurement', 'manajemen-purchasing']);
        if (! $isManagement && in_array($request->extraction_status, ['submitted', 'approved', 'sent', 'complete', 'cancelled'], true)) {
            throw ValidationException::withMessages([
                'status' => 'Request pada status ini tidak dapat diubah.',
            ]);
        }
    }

    /**
     * Pastikan satu baris item selalu tertaut ke master Item.
     *
     * Nama dicocokkan lewat ItemMasterService (persis, alias, atau mirip 95%+);
     * bila belum ada, master item baru dibuat dengan nomor ITM-###. Dipakai oleh
     * tambah item, split sub-item, dan edit nama agar tidak ada baris yang
     * tertinggal tanpa item_id.
     *
     * @param bool $exactOnly Jika true, hanya cocokkan 100% exact/alias (untuk inline edit)
     * @return array{item_id: int|null, unit_id: int|null}
     */
    private function autoMapToMaster(?string $nameRaw, ?int $unitId, ?string $spec = null, bool $exactOnly = false): array
    {
        $name = trim((string) $nameRaw);

        if ($name === '') {
            return ['item_id' => null, 'unit_id' => $unitId];
        }

        try {
            $resolution = app(ItemMasterService::class)->resolveOrCreate($name, $unitId, null, $spec, $exactOnly);
        } catch (\Throwable $e) {
            // Kegagalan mapping tidak boleh menggagalkan penyimpanan baris item;
            // baris tetap tersimpan dengan needs_review dan bisa di-map ulang
            // lewat `php artisan items:map-unmapped`.
            report($e);

            return ['item_id' => null, 'unit_id' => $unitId];
        }

        return [
            'item_id' => $resolution['item']->id,
            'unit_id' => $unitId ?? $resolution['item']->unit_id,
        ];
    }

    /** Update atomik dengan optimistic lock pada kolom version. */
    private function atomicUpdate(RequestModel $request, int $clientVersion, array $data): void
    {
        $affected = RequestModel::whereKey($request->id)
            ->where('version', $clientVersion)
            ->update(array_merge($data, ['version' => DB::raw('version + 1')]));

        if ($affected === 0) {
            throw ValidationException::withMessages([
                'version' => 'Data sudah diperbarui pengguna lain. Muat ulang halaman.',
            ]);
        }

        $request->refresh();
    }

    /**
     * Cari nomor baris berikutnya untuk item baru: isi gap (nomor yang loncat/terhapus)
     * dulu sebelum append ke akhir. Soft-deleted items tidak dihitung.
     */
    private function findNextLineNo(RequestModel $request): int
    {
        $existing = $request->items()
            ->pluck('line_no')
            ->unique()
            ->sort()
            ->values()
            ->all();

        if (empty($existing)) {
            return 1;
        }

        $max = max($existing);

        // Cari gap dari 1 sampai $max
        for ($i = 1; $i <= $max; $i++) {
            if (! in_array($i, $existing, true)) {
                return $i;
            }
        }

        // Tidak ada gap: lanjut ke nomor berikutnya
        return $max + 1;
    }
}
