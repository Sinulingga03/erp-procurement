<?php

namespace App\Http\Controllers\Procurement;

use App\Http\Controllers\Controller;
use App\Models\Item;
use App\Models\PriceOption;
use Illuminate\Http\Request;
use Inertia\Inertia;

class ItemPriceController extends Controller
{
    private const APPROVED_STATUSES = ['approved', 'sent', 'complete'];

    public function index(Request $httpRequest)
    {
        $q = trim((string) $httpRequest->get('q', ''));
        $status = trim((string) $httpRequest->get('status', ''));
        $perPage = in_array((int) $httpRequest->get('per_page', 15), [10, 15, 25, 50], true)
            ? (int) $httpRequest->get('per_page', 15)
            : 15;

        $itemsQuery = Item::query()
            ->with('unit:id,code,name')
            ->whereHas('requestItems.priceOptions', function ($optQ) use ($status) {
                $optQ->whereHas('requestItem.request', function ($rq) use ($status) {
                    $rq->whereNull('deleted_at');
                    if ($status === 'approved') {
                        $rq->whereIn('extraction_status', self::APPROVED_STATUSES);
                    } elseif ($status !== '') {
                        $rq->where('extraction_status', $status);
                    }
                });
            })
            ->when($q !== '', function ($query) use ($q) {
                $query->where(function ($sub) use ($q) {
                    $sub->where('name', 'like', "%{$q}%")
                        ->orWhere('code', 'like', "%{$q}%")
                        ->orWhere('category', 'like', "%{$q}%")
                        ->orWhereHas('requestItems.priceOptions', function ($optQ) use ($q) {
                            $optQ->where('label', 'like', "%{$q}%")
                                ->orWhere('brand', 'like', "%{$q}%")
                                ->orWhereHas('vendor', fn ($vq) => $vq->where('name', 'like', "%{$q}%"));
                        });
                });
            })
            ->orderBy('name');

        $items = $itemsQuery->paginate($perPage)->withQueryString();

        $itemIds = $items->getCollection()->pluck('id')->all();

        $stats = [];
        if (! empty($itemIds)) {
            $options = PriceOption::query()
                ->whereHas('requestItem', function ($qi) use ($itemIds, $status) {
                    $qi->whereIn('item_id', $itemIds)
                        ->whereHas('request', function ($rq) use ($status) {
                            $rq->whereNull('deleted_at');
                            if ($status === 'approved') {
                                $rq->whereIn('extraction_status', self::APPROVED_STATUSES);
                            } elseif ($status !== '') {
                                $rq->where('extraction_status', $status);
                            }
                        });
                })
                ->with([
                    'requestItem:id,request_id,item_id',
                    'requestItem.request:id,extraction_status',
                ])
                ->orderByDesc('id')
                ->get(['id', 'request_item_id', 'cost_price', 'is_selected']);

            foreach ($options as $opt) {
                $iid = (int) $opt->requestItem->item_id;
                $reqStatus = $opt->requestItem->request->extraction_status ?? '';
                if (! isset($stats[$iid])) {
                    $stats[$iid] = [
                        'total_options' => 0,
                        'approved_count' => 0,
                        'latest_approved_price' => null,
                        'latest_price' => (float) $opt->cost_price,
                    ];
                }
                $stats[$iid]['total_options']++;
                if ($opt->is_selected && in_array($reqStatus, self::APPROVED_STATUSES, true)) {
                    $stats[$iid]['approved_count']++;
                    if ($stats[$iid]['latest_approved_price'] === null) {
                        $stats[$iid]['latest_approved_price'] = (float) $opt->cost_price;
                    }
                }
            }
        }

        $items->getCollection()->transform(function ($item) use ($stats) {
            $st = $stats[$item->id] ?? [
                'total_options' => 0,
                'approved_count' => 0,
                'latest_approved_price' => null,
                'latest_price' => null,
            ];

            return [
                'id' => $item->id,
                'code' => $item->code,
                'name' => $item->name,
                'category' => $item->category,
                'unit_name' => $item->unit?->name ?? $item->unit?->code ?? '-',
                'total_options' => $st['total_options'],
                'approved_count' => $st['approved_count'],
                'latest_approved_price' => $st['latest_approved_price'],
                'latest_price' => $st['latest_price'],
            ];
        });

        return Inertia::render('Procurement/ItemPrices/Index', [
            'items' => $items,
            'filters' => [
                'q' => $q,
                'status' => $status,
                'per_page' => $perPage,
            ],
        ]);
    }

    public function options(Request $httpRequest)
    {
        $itemId = (int) $httpRequest->get('item_id', 0);
        $status = trim((string) $httpRequest->get('status', ''));

        if ($itemId <= 0) {
            return response()->json(['data' => []]);
        }

        $options = PriceOption::query()
            ->whereHas('requestItem', function ($q) use ($itemId, $status) {
                $q->where('item_id', $itemId)
                    ->whereHas('request', function ($rq) use ($status) {
                        $rq->whereNull('deleted_at');
                        if ($status === 'approved') {
                            $rq->whereIn('extraction_status', self::APPROVED_STATUSES);
                        } elseif ($status !== '') {
                            $rq->where('extraction_status', $status);
                        }
                    });
            })
            ->with([
                'vendor:id,name',
                'taxRate:id,name,rate',
                'requestItem:id,request_id,item_id,name_raw',
                'requestItem.item:id,name',
                'requestItem.remarks:id,request_item_id,column_id,value,print_on_quotation',
                'requestItem.remarks.column:id,label,print_on_quotation',
                'requestItem.request:id,request_number,request_date,extraction_status,pic_id',
                'requestItem.request.pic:id,name',
            ])
            ->orderByDesc('id')
            ->limit(100)
            ->get();

        $rows = $options->map(function (PriceOption $opt) {
            $reqItem = $opt->requestItem;
            $req = $reqItem?->request;
            $reqStatus = (string) ($req?->extraction_status ?? '');
            $isApproved = (bool) $opt->is_selected && in_array($reqStatus, self::APPROVED_STATUSES, true);

            $printedRemark = collect($reqItem?->remarks ?? [])
                ->filter(fn ($r) => (bool) $r->print_on_quotation && (bool) $r->column?->print_on_quotation)
                ->map(fn ($r) => trim((string) $r->value))
                ->filter(fn (string $val) => $val !== '')
                ->implode(' | ');

            return [
                'id' => $opt->id,
                'kind' => $opt->kind ?? 'vendor',
                'vendor_id' => $opt->vendor_id,
                'vendor_name' => $opt->vendor?->name ?: $opt->label,
                'item_name' => $reqItem?->item?->name ?: ($reqItem?->name_raw ?? ''),
                'printed_remark' => $printedRemark !== '' ? $printedRemark : null,
                'label' => $opt->label,
                'brand' => $opt->brand,
                'cost_price' => (float) $opt->cost_price,
                'price_includes_tax' => (bool) $opt->price_includes_tax,
                'tax_rate_id' => $opt->tax_rate_id,
                'tax_rate_name' => $opt->taxRate?->name,
                'availability' => $opt->availability ?: 'ready',
                'lead_time_days' => $opt->lead_time_days,
                'lead_time_unit' => $opt->lead_time_unit ?: 'hari',
                'is_selected' => (bool) $opt->is_selected,
                'is_approved' => $isApproved,
                'extraction_status' => $reqStatus,
                'pic_name' => $req?->pic?->name,
                'request_id' => $req?->id,
                'request_number' => $req?->request_number,
                'request_date' => $req?->request_date?->format('Y-m-d'),
                'note' => $opt->note,
            ];
        })->values();

        return response()->json(['data' => $rows]);
    }
}
