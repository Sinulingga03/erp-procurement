<?php

namespace App\Http\Controllers\Procurement;

use App\Http\Controllers\Controller;
use App\Models\Item;
use App\Models\PriceOption;
use Illuminate\Http\Request;
use Inertia\Inertia;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\Alignment;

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

        $itemsQuery = $this->filteredItemsQuery($q, $status)
            ->orderBy('name');

        $items = $itemsQuery->paginate($perPage)->withQueryString();

        $itemIds = $items->getCollection()->pluck('id')->all();
        $stats = $this->priceStats($itemIds, $status);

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

    public function export(Request $httpRequest)
    {
        $q = trim((string) $httpRequest->get('q', ''));
        $status = trim((string) $httpRequest->get('status', ''));

        $items = $this->filteredItemsQuery($q, $status)
            ->with('unit:id,code,name')
            ->orderBy('name')
            ->get();

        $itemIds = $items->pluck('id')->all();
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
                'vendor:id,name',
                'taxRate:id,name',
                'requestItem:id,request_id,item_id,name_raw',
                'requestItem.remarks:id,request_item_id,value,print_on_quotation',
                'requestItem.request:id,request_number,request_date,extraction_status,pic_id',
                'requestItem.request.pic:id,name',
            ])
            ->orderBy('request_item_id')
            ->orderByDesc('id')
            ->get();
        $optionsByItem = $options->groupBy(fn (PriceOption $option) => $option->requestItem?->item_id);

        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Referensi Harga');

        $lastColumn = 'R';
        $sheet->mergeCells("A1:{$lastColumn}1");
        $sheet->setCellValue('A1', 'Daftar Referensi Harga per Item');
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14)->getColor()->setARGB('14201C');

        $filterDesc = [];
        if ($q !== '') {
            $filterDesc[] = 'Pencarian: '.$q;
        }
        if ($status !== '') {
            $statusLabel = $status === 'approved' ? 'Disetujui (Approved/Sent/Complete)' : ucfirst($status);
            $filterDesc[] = 'Status: '.$statusLabel;
        }
        $sheet->mergeCells("A2:{$lastColumn}2");
        $sheet->setCellValue('A2', 'Diekspor '.now()->format('d/m/Y H:i').' · '.count($itemIds).' item'.(empty($filterDesc) ? '' : ' · '.implode(' · ', $filterDesc)));
        $sheet->getStyle('A2')->getFont()->setItalic(true)->setSize(10)->getColor()->setARGB('55645D');

        $headers = ['No', 'Kode Item', 'Nama Item', 'Kategori', 'Satuan', 'Referensi/Vendor', 'Brand', 'Harga', 'Pajak', 'Ketersediaan', 'Lead Time', 'No. Request', 'Tanggal Request', 'Status Request', 'Dipilih', 'PIC', 'Nama Item di Request', 'Catatan'];
        $sheet->fromArray($headers, null, 'A4');
        $headerStyle = $sheet->getStyle("A4:{$lastColumn}4");
        $headerStyle->getFont()->setBold(true)->getColor()->setARGB('FFFFFF');
        $headerStyle->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('0F5C4D');
        $headerStyle->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER)->setWrapText(true);
        $sheet->getRowDimension(4)->setRowHeight(32);

        $statusLabels = [
            'extracting' => 'Ekstraksi PDF', 'needs_review' => 'Perlu Review',
            'in_pricing' => 'Input Harga', 'submitted' => 'Menunggu Approval',
            'returned' => 'Dikembalikan', 'approved' => 'Disetujui',
            'sent' => 'Terkirim', 'complete' => 'Selesai', 'cancelled' => 'Dibatalkan',
        ];
        $row = 5;
        foreach ($items as $i => $item) {
            $itemOptions = $optionsByItem->get($item->id, collect());
            if ($itemOptions->isEmpty()) {
                $itemOptions = collect([null]);
            }

            foreach ($itemOptions as $option) {
                $request = $option?->requestItem?->request;
                $remarks = collect($option?->requestItem?->remarks ?? [])
                    ->filter(fn ($remark) => (bool) $remark->print_on_quotation)
                    ->pluck('value')->filter()->implode(' | ');
                $availability = $option?->availability === 'indent'
                    ? 'Indent '.($option?->lead_time_days ?? '?').' '.($option?->lead_time_unit ?: 'hari')
                    : ($option ? 'Ready' : '—');
                $price = $option ? 'Rp '.number_format((float) $option->cost_price, 2, ',', '.') : '—';

                $sheet->fromArray([
                    $i + 1,
                    $this->sanitizeCell((string) ($item->code ?? '—')),
                    $this->sanitizeCell((string) ($item->name ?? '—')),
                    $this->sanitizeCell((string) ($item->category ?? '—')),
                    $this->sanitizeCell((string) ($item->unit?->name ?? $item->unit?->code ?? '—')),
                    $this->sanitizeCell((string) ($option?->vendor?->name ?: $option?->label ?: '—')),
                    $this->sanitizeCell((string) ($option?->brand ?? '—')),
                    $price,
                    $this->sanitizeCell((string) ($option?->taxRate?->name ?? 'Tanpa pajak')),
                    $availability,
                    $option?->lead_time_days !== null ? $option->lead_time_days.' '.($option->lead_time_unit ?: 'hari') : '—',
                    $this->sanitizeCell((string) ($request?->request_number ?? '—')),
                    $request?->request_date?->format('d/m/Y') ?? '—',
                    $statusLabels[$request?->extraction_status ?? ''] ?? ($request?->extraction_status ?? '—'),
                    $option ? ($option->is_selected ? 'Ya' : 'Tidak') : '—',
                    $this->sanitizeCell((string) ($request?->pic?->name ?? '—')),
                    $this->sanitizeCell((string) ($option?->requestItem?->name_raw ?? '—')),
                    $this->sanitizeCell(trim(implode(' | ', array_filter([$remarks, $option?->note ?? ''])))),
                ], null, "A{$row}");

                $statusCell = $sheet->getCell("N{$row}");
                $statusColor = match ($request?->extraction_status) {
                    'approved', 'complete' => 'DDF0E8',
                    'sent', 'submitted', 'extracting' => 'DCE8F5',
                    'in_pricing', 'needs_review', 'returned' => 'FBE9CC',
                    'cancelled' => 'F8DAD3',
                    default => 'F1F4F2',
                };
                $statusCell->getStyle()->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB($statusColor);
                $statusCell->getStyle()->getFont()->setBold(true);
                $row++;
            }
        }

        foreach (range('A', $lastColumn) as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }
        $sheet->freezePane('F5');
        $sheet->setAutoFilter("A4:{$lastColumn}".($row - 1));
        $sheet->getStyle("A5:{$lastColumn}".($row - 1))->getAlignment()->setVertical(Alignment::VERTICAL_TOP)->setWrapText(true);

        $writer = IOFactory::createWriter($spreadsheet, 'Xlsx');
        $filename = 'daftar-harga-item-'.now()->format('Ymd-His').'.xlsx';

        return response()->streamDownload(function () use ($writer) {
            $writer->save('php://output');
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    private function filteredItemsQuery(string $q, string $status)
    {
        return Item::query()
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
            });
    }

    private function priceStats(array $itemIds, string $status): array
    {
        $stats = [];
        if (empty($itemIds)) {
            return $stats;
        }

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

        return $stats;
    }

    private function sanitizeCell(string $value): string
    {
        if ($value === '' || $value === null) {
            return '';
        }

        $first = mb_substr($value, 0, 1);
        if (in_array($first, ['=', '+', '-', '@'], true)) {
            return "'".$value;
        }

        return $value;
    }
}
