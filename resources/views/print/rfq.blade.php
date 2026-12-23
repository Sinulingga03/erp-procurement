<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>RFQ {{ $request->request_number }}</title>
@php
    // Durasi indent tersimpan dalam hari; tampilkan sesuai satuan pilihan (hari/minggu/bulan).
    $leadText = function ($value, $unit = 'hari') {
        if ($value === null || $value === '' || $value === '-') {
            return '';
        }
        $unit = in_array($unit, ['hari', 'minggu', 'bulan'], true) ? $unit : 'hari';
        $divisor = $unit === 'minggu' ? 7 : ($unit === 'bulan' ? 30 : 1);
        $amount = round(((float) $value) / $divisor, 2);
        $text = rtrim(rtrim(number_format($amount, 2, ',', '.'), '0'), ',');
        return $text . ' ' . $unit;
    };
    
    $rupiah = function ($value) {
        $v = round((float) $value);
        if ($v >= 1_000_000_000) {
            return 'Rp ' . number_format($v / 1_000_000_000, 1, ',', '.') . ' M';
        } elseif ($v >= 1_000_000) {
            return 'Rp ' . number_format($v / 1_000_000, 1, ',', '.') . ' Jt';
        } else {
            return 'Rp ' . number_format($v, 0, ',', '.');
        }
    };
@endphp
    <style>
        @page { size: A4 landscape; margin: 10mm 10mm 12mm 10mm; }
        * { box-sizing: border-box; }
        body {
            font-family: 'DejaVu Sans', Arial, sans-serif;
            font-size: 8.5px;
            color: #1a1a1a;
            margin: 0;
        }
        
        /* Header */
        .header-table { width: 100%; border-collapse: collapse; margin-bottom: 6px; }
        .header-table td { vertical-align: top; padding: 0; }
        .company-name { font-size: 14px; font-weight: bold; letter-spacing: .3px; color: #0F5C4D; }
        .company-meta { font-size: 7.5px; color: #4a4a4a; line-height: 1.4; }
        .doc-title {
            font-size: 12px; font-weight: bold; text-align: right;
            text-transform: uppercase; letter-spacing: .4px;
        }
        .doc-sub { font-size: 7.5px; text-align: right; color: #555; margin-top: 1px; }
        .doc-no { font-size: 9.5px; text-align: right; margin-top: 2px; font-weight: bold; }
        .rule { border-top: 2px solid #0F5C4D; margin: 4px 0 6px; }
        
        /* Customer info grid */
        .customer-grid { 
            display: table; width: 100%; margin-bottom: 7px; 
            border-collapse: separate; border-spacing: 4px 0;
        }
        .customer-cell { 
            display: table-cell; width: 25%; 
            background: #F7FAF9; border: 1px solid #cfd8d5; border-radius: 3px;
            padding: 4px 6px; vertical-align: top;
        }
        .cust-label { font-size: 7px; color: #666; text-transform: uppercase; letter-spacing: .4px; }
        .cust-value { font-weight: bold; font-size: 8.5px; margin-top: 1px; }
        
        /* Summary Dashboard */
        .summary-dash { 
            display: table; width: 100%; margin-bottom: 8px;
            border-collapse: separate; border-spacing: 5px 0;
        }
        .summary-card { 
            display: table-cell; width: 25%;
            background: linear-gradient(135deg, #EAF5F0 0%, #F7FAF9 100%);
            border: 1px solid #A2D3C2; border-radius: 4px;
            padding: 6px 8px; text-align: center;
        }
        .sum-label { font-size: 7px; color: #0B4A3D; text-transform: uppercase; letter-spacing: .5px; margin-bottom: 3px; }
        .sum-value { font-size: 16px; font-weight: bold; color: #0F5C4D; line-height: 1.1; }
        .sum-sub { font-size: 6.5px; color: #555; margin-top: 2px; }
        
        /* Section header */
        .section-title {
            font-size: 10px; font-weight: bold; margin: 8px 0 5px;
            padding: 4px 6px; background: #0F5C4D; color: #fff;
            border-radius: 3px; text-transform: uppercase; letter-spacing: .3px;
        }

        /* Item block */
        .item { margin-bottom: 6px; page-break-inside: avoid; }
        .item-head { width: 100%; border-collapse: collapse; margin-bottom: 2px; }
        .item-head td { padding: 2px 4px; font-size: 8px; vertical-align: top; }
        .item-no { width: 16px; font-weight: bold; color: #0B4A3D; }
        .item-name { font-weight: bold; font-size: 9px; }
        .item-sub { color: #555; font-size: 7.5px; }
        .pill {
            display: inline-block; padding: 1px 5px; border-radius: 7px;
            font-size: 7px; font-weight: bold;
        }
        .pill-ready { background: #DDF0E8; color: #0B4A3D; border: 1px solid #A2D3C2; }
        .pill-indent { background: #FBE9CC; color: #6B3F05; border: 1px solid #E7C88F; }

        /* Comparison table */
        table.cmp { width: 100%; border-collapse: collapse; margin-left: 16px; }
        table.cmp th {
            background: #0F5C4D; color: #fff; font-size: 7px; font-weight: bold;
            padding: 2.5px 3px; border: 1px solid #0F5C4D; text-align: left;
            text-transform: uppercase; letter-spacing: .2px;
        }
        table.cmp td {
            font-size: 7.5px; padding: 2.5px 3px; border: 1px solid #cfd8d5;
            vertical-align: top;
        }
        table.cmp tr.alt td { background: #F7FAF9; }
        table.cmp tr.chosen td { background: #EAF5F0; font-weight: bold; }
        .num { text-align: right; white-space: nowrap; }
        .center { text-align: center; }
        .muted { color: #777; }
        .tag-sel {
            display: inline-block; font-size: 6.5px; font-weight: bold;
            background: #0F5C4D; color: #fff; padding: 0 3px; border-radius: 2px;
            margin-left: 3px;
        }
        
        /* Variance badge */
        .var-badge {
            display: inline-block; padding: 2px 4px; border-radius: 3px;
            font-size: 6.5px; font-weight: bold;
        }
        .var-base { background: #E0E0E0; color: #555; }
        .var-low { background: #DDF0E8; color: #0B4A3D; }
        .var-med { background: #FEF3C7; color: #92400E; }
        .var-high { background: #FEE2E2; color: #991B1B; }

        /* Tax indicator */
        .tax-note {
            display: inline-block; font-size: 6px; font-weight: bold;
            background: #FEF3C7; color: #92400E; padding: 1px 4px;
            border-radius: 2px; margin-left: 4px; border: 1px solid #FDE68A;
        }

        /* Subtotal row */
        .subtotal-row {
            background: #E8F4F1; font-weight: bold; border-top: 2px solid #0F5C4D;
        }
        .subtotal-row td { padding: 5px 4px; font-size: 8.5px; }
        
        /* Grand total */
        .grand-row {
            background: #0F5C4D; color: #fff; font-weight: bold; font-size: 10px;
        }
        .grand-row td { padding: 7px 4px; }
        
        /* Attachment */
        .att-thumb { max-width: 80px; max-height: 55px; border: 1px solid #cfd8d5; border-radius: 2px; }
        .att-file { font-size: 6.5px; color: #0B4A3D; font-weight: bold; word-break: break-all; }
        .att-wrap { margin-top: 2px; }
        .att-actions { margin-top: 2px; display: flex; gap: 2px; flex-wrap: wrap; }
        .btn-mini {
            font-family: inherit; font-size: 6px; line-height: 1;
            padding: 2px 4px; border: 1px solid #0F5C4D; border-radius: 2px;
            background: #fff; color: #0B4A3D; cursor: pointer; text-decoration: none;
            display: inline-block;
        }
        .btn-mini:hover { background: #EAF5F0; }
        .empty-opt { font-size: 7.5px; color: #888; font-style: italic; padding: 3px 4px; }

        /* Toolbar */
        .toolbar {
            position: sticky; top: 0; z-index: 20;
            display: flex; align-items: center; gap: 5px; flex-wrap: wrap;
            background: #0F5C4D; color: #fff; padding: 5px 7px;
            margin-bottom: 8px; border-radius: 3px;
            font-family: 'Segoe UI', Arial, sans-serif; font-size: 10px;
        }
        .toolbar .tb-title { font-weight: bold; margin-right: 5px; }
        .toolbar button {
            font-family: inherit; font-size: 10px; padding: 3px 8px;
            border: 1px solid #fff; border-radius: 3px;
            background: #fff; color: #0B4A3D; font-weight: bold; cursor: pointer;
        }
        .toolbar button:hover { background: #DDF0E8; }
        .toolbar .tb-msg { font-size: 9px; opacity: .95; margin-left: auto; }
        @media print { .no-print { display: none !important; } }

        /* Signatures */
        .sign-table { width: 100%; border-collapse: collapse; margin-top: 10px; page-break-inside: avoid; }
        .sign-table td { width: 33.33%; text-align: center; font-size: 7.5px; padding-top: 3px; }
        .sign-space { height: 35px; }
        .sign-line { border-top: 1px solid #333; margin: 0 15px; padding-top: 2px; font-weight: bold; }
        .sign-role { font-size: 7px; color: #666; }
        .footnote { margin-top: 6px; font-size: 6.5px; color: #777; line-height: 1.35; }
    </style>
</head>
<body>

<div class="toolbar no-print">
    <span class="tb-title">Salin RFQ</span>
    <button type="button" onclick="copyRfqText()">Salin semua teks</button>
    <button type="button" onclick="copyRfqTable()">Salin tabel item</button>
    <span class="tb-msg" id="copyStatus" aria-live="polite">Teks siap ditempel ke Excel atau chat.</span>
</div>

<table class="header-table">
    <tr>
        <td style="width: 62%;">
            <div class="company-name">{{ $company->name ?? 'PT SILLO GROUP' }}</div>
            <div class="company-meta">
                @if(!empty($company->address)){{ $company->address }}<br>@endif
                @if(!empty($company->phone))Telp: {{ $company->phone }} @endif
                @if(!empty($company->email)) &nbsp;|&nbsp; {{ $company->email }}@endif
            </div>
        </td>
        <td style="width: 38%;">
            <div class="doc-title">Pembanding Harga Vendor</div>
            <div class="doc-sub">Request for Quotation (RFQ)</div>
            <div class="doc-no">No: RFQ-{{ $request->request_number }}</div>
            <div class="doc-sub">Tanggal: {{ \Carbon\Carbon::parse($today)->isoFormat('D MMMM Y') }}</div>
        </td>
    </tr>
</table>

<div class="rule"></div>

<div class="customer-grid">
    <div class="customer-cell">
        <div class="cust-label">Customer</div>
        <div class="cust-value">{{ $request->customer->name ?? '-' }}</div>
    </div>
    <div class="customer-cell">
        <div class="cust-label">Kapal / Vessel</div>
        <div class="cust-value">{{ $request->vessel->name ?? $request->vessel_name_custom ?? '-' }}</div>
    </div>
    <div class="customer-cell">
        <div class="cust-label">PIC</div>
        <div class="cust-value">{{ $rfqPic->name ?? $request->pic->name ?? '-' }}</div>
    </div>
    <div class="customer-cell">
        <div class="cust-label">Tgl Request</div>
        <div class="cust-value">{{ $request->request_date ? \Carbon\Carbon::parse($request->request_date)->isoFormat('D MMM Y') : '-' }}</div>
    </div>
</div>

<!-- Summary Dashboard -->
<div class="summary-dash">
    <div class="summary-card">
        <div class="sum-label">Total Value</div>
        <div class="sum-value">{{ $rupiah($summary['total_value']) }}</div>
        <div class="sum-sub">{{ $summary['total_items'] }} items terpilih</div>
    </div>
    <div class="summary-card">
        <div class="sum-label">Total Items</div>
        <div class="sum-value">{{ $summary['total_items'] }}</div>
        <div class="sum-sub">{{ count($grouped) }} kategori</div>
    </div>
    <div class="summary-card">
        <div class="sum-label">Vendor Terlibat</div>
        <div class="sum-value">{{ $summary['vendor_count'] }}</div>
        <div class="sum-sub">Pembanding harga</div>
    </div>
    <div class="summary-card">
        <div class="sum-label">Largest Item</div>
        <div class="sum-value">{{ $summary['largest_item'] ? $rupiah($summary['largest_item']['total']) : '-' }}</div>
        <div class="sum-sub">{{ $summary['largest_item'] ? 'Item #' . $summary['largest_item']['index'] : 'N/A' }}</div>
    </div>
</div>

@php $sectionIndex = 0; @endphp
@foreach($grouped as $category => $catItems)
    @php $sectionIndex++; @endphp
    <div class="section-title">{{ $category }} (Bagian {{ $sectionIndex }} dari {{ count($grouped) }})</div>
    
    @foreach($catItems as $item)
        <div class="item">
            <table class="item-head">
                <tr>
                    <td class="item-no">{{ $item['index'] }}.</td>
                    <td>
                        <span class="item-name">{{ $item['item_name'] ?: '-' }}</span>
                        <span class="item-sub"> &nbsp;[{{ $item['item_code'] }}]</span>
                        @if($item['spec'] && $item['spec'] !== '-')
                            <div class="item-sub">Spec: {{ $item['spec'] }}</div>
                        @endif
                        @if($item['remark'])
                            <div class="item-sub">Keterangan: {{ $item['remark'] }}</div>
                        @endif
                    </td>
                    <td style="width: 85px; text-align: right;">
                        <span class="item-sub">Qty</span><br>
                        <strong>{{ number_format((float) $item['qty'], 2, ',', '.') }} {{ $item['unit'] }}</strong>
                    </td>
                    <td style="width: 110px; text-align: right;">
                        <span class="pill {{ strtolower($item['availability']) === 'indent' ? 'pill-indent' : 'pill-ready' }}">
                            {{ ucfirst(strtolower($item['availability'])) }}
                        </span>
                        @if(strtolower($item['availability']) === 'indent' && !empty($item['lead_time']) && $item['lead_time'] !== '-')
                            <div class="item-sub">{{ $leadText($item['lead_time'], $item['lead_time_unit'] ?? 'hari') }}</div>
                        @endif
                    </td>
                </tr>
            </table>

            @if(count($item['options']))
                @php
                    $basePrice = collect($item['options'])->where('is_selected', true)->first()['dpp'] ?? 
                                 collect($item['options'])->min('dpp');
                @endphp
                <table class="cmp">
                    <thead>
                        <tr>
                            <th style="width: 15%;">Vendor</th>
                            <th style="width: 8%;">Merek</th>
                            <th style="width: 9%;">Status</th>
                            <th class="center" style="width: 10%;">Harga Stlh Disc</th>
                            <th class="center" style="width: 10%;">Harga Pokok (Satuan)</th>
                            <th class="center" style="width: 5%;">Diskon</th>
                            <th class="center" style="width: 5%;">Pajak%</th>
                            <th class="center" style="width: 10%;">Nilai Pajak (Satuan)</th>
                            <th class="center" style="width: 11%;">Total (Qty)</th>
                            <th class="center" style="width: 6%;">Variance</th>
                            <th style="width: 11%;">Catatan</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($item['options'] as $i => $opt)
                            @php
                                $variance = $basePrice > 0 ? (($opt['dpp'] - $basePrice) / $basePrice) * 100 : 0;
                                $varClass = $variance == 0 ? 'var-base' : ($variance <= 15 ? 'var-low' : ($variance <= 50 ? 'var-med' : 'var-high'));
                                $varText = $variance == 0 ? 'Base' : ($variance > 0 ? '+' : '') . number_format($variance, 0) . '%';
                            @endphp
                            <tr class="{{ $opt['is_selected'] ? 'chosen' : ($i % 2 ? 'alt' : '') }}">
                                <td>
                                    {{ $opt['vendor'] !== '-' ? $opt['vendor'] : ($opt['label'] ?: 'Manual') }}
                                    @if($opt['is_selected'])<span class="tag-sel">DIPILIH</span>@endif
                                </td>
                                <td>{{ $opt['brand'] }}</td>
                                <td>
                                    @php
                                        $av = $opt['availability'] === '-' ? '-' : ucfirst(strtolower($opt['availability']));
                                        $ltDays = $opt['lead_time_days'] ?? null;
                                        $lt = (!empty($ltDays) && $ltDays !== '-') ? ' - ' . $leadText($ltDays, $opt['lead_time_unit'] ?? 'hari') : '';
                                    @endphp
                                    {{ $av }}{{ strtolower($opt['availability']) === 'indent' ? $lt : '' }}
                                </td>
                                <td class="center">@if((float) ($opt['discount_pct'] ?? 0) > 0){{ number_format((float) $opt['dpp'], 0, ',', '.') }}@endif</td>
                                <td class="center">{{ number_format((float) ($opt['base_cost'] ?? 0), 0, ',', '.') }}</td>
                                <td class="center">
                                    @if((float) ($opt['discount_pct'] ?? 0) > 0)
                                        {{ rtrim(rtrim(number_format((float) $opt['discount_pct'], 2, ',', '.'), '0'), ',') }}%
                                    @else
                                        -
                                    @endif
                                </td>
                                <td class="center">
                                    @if((float) ($opt['tax_rate'] ?? 0) > 0)
                                        {{ rtrim(rtrim(number_format((float) $opt['tax_rate'], 2, ',', '.'), '0'), ',') }}%
                                    @else
                                        -
                                    @endif
                                </td>
                                <td class="center">
                                    @if((float) ($opt['tax'] ?? 0) > 0)
                                        {{ number_format((float) $opt['tax'], 0, ',', '.') }}
                                    @else
                                        -
                                    @endif
                                </td>
                                <td class="center">{{ number_format((float) $opt['total_price'], 0, ',', '.') }}</td>
                                <td class="center"><span class="var-badge {{ $varClass }}">{{ $varText }}</span></td>
                                <td>
                                    {{ $opt['note'] }}
                                    @if(!empty($opt['price_includes_tax']))
                                        <span class="tax-note">[Termasuk PPN]</span>
                                    @endif
                                    @if(!empty($opt['attachment']))
                                        <div class="att-wrap">
                                            @if($opt['attachment']['is_image'] && !empty($opt['attachment']['data_uri']))
                                                <img class="att-thumb"
                                                     src="{{ $opt['attachment']['data_uri'] }}"
                                                     alt="{{ $opt['attachment']['name'] }}"
                                                     data-copy-src="{{ $opt['attachment']['data_uri'] }}">
                                            @else
                                                <div class="att-file">Lampiran: {{ $opt['attachment']['name'] }} ({{ strtoupper($opt['attachment']['extension']) }})</div>
                                            @endif
                                            <div class="att-actions no-print">
                                                <button type="button" class="btn-mini"
                                                        onclick="copyImage(this)">Salin Gambar</button>
                                                <a class="btn-mini"
                                                   href="{{ $opt['attachment']['data_uri'] ?? $opt['attachment']['url'] }}"
                                                   download="{{ $opt['attachment']['name'] }}"
                                                   target="_blank"
                                                   rel="noopener">Unduh</a>
                                            </div>
                                        </div>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @else
                <div class="empty-opt" style="margin-left:16px;">Belum ada opsi harga vendor untuk item ini.</div>
            @endif
        </div>
    @endforeach
    
    @php
        $sectionTotal = collect($catItems)->sum(function ($it) {
            $sel = collect($it['options'])->firstWhere('is_selected', true);
            return $sel ? $sel['total_price'] : 0;
        });
    @endphp
    <table class="cmp">
        <tbody>
            <tr class="subtotal-row">
                <td colspan="7">Subtotal {{ $category }} ({{ count($catItems) }} items)</td>
                <td class="center" style="font-size: 9px;">{{ number_format($sectionTotal, 0, ',', '.') }}</td>
                <td colspan="2"></td>
            </tr>
        </tbody>
    </table>
@endforeach

@if($request->notes)
    <div class="no-print" style="margin-top: 7px; font-size: 8px;">
        <strong>Catatan Request:</strong> {{ $request->notes }}
    </div>
@endif

<!-- Grand Total -->
<table class="cmp" style="margin-top: 10px;">
    <tbody>
        <tr class="grand-row">
            <td colspan="7">GRAND TOTAL ({{ $summary['total_items'] }} items)</td>
            <td class="center" style="font-size: 12px;">{{ number_format($summary['total_value'], 0, ',', '.') }}</td>
            <td colspan="2"></td>
        </tr>
    </tbody>
</table>

<table class="sign-table">
    <tr>
        <td>
            <div class="sign-role">Dibuat Oleh,</div>
            <div class="sign-space"></div>
            <div class="sign-line">{{ $request->pic->name ?? 'PIC Procurement' }}</div>
            <div class="sign-role">PIC Procurement</div>
        </td>
        <td>
            <div class="sign-role">Diperiksa Oleh,</div>
            <div class="sign-space"></div>
            <div class="sign-line">Admin</div>
            <div class="sign-role">Admin</div>
        </td>
        <td>
            <div class="sign-role">Disetujui Oleh,</div>
            <div class="sign-space"></div>
            <div class="sign-line">Manajemen Purchasing</div>
            <div class="sign-role">Approval</div>
        </td>
    </tr>
</table>

<div class="footnote">
    Dokumen ini merupakan rekap pembanding harga dari beberapa vendor untuk diteruskan ke Admin
    sebagai dasar penyusunan quotation (RFQ). Harga ditampilkan sesuai input PIC; markup penjualan
    belum diterapkan pada tahap ini.
</div>

@php
    /* Data baris untuk salin-tempel: satu baris = satu opsi harga vendor. */
    $copyRows = [];
    foreach ($items as $it) {
        $base = [
            'no'     => (string) $it['index'],
            'item'   => (string) ($it['item_name'] ?: '-'),
            'code'   => (string) ($it['item_code'] ?: '-'),
            'spec'   => (string) ($it['spec'] ?: '-'),
            'qty'    => (float) $it['qty'],
            'unit'   => (string) ($it['unit'] ?: '-'),
            'status' => $it['availability'] === '-' ? '-' : ucfirst(strtolower((string) $it['availability'])),
            'lead'   => $leadText($it['lead_time'] ?? null, $it['lead_time_unit'] ?? 'hari'),
        ];

        if (empty($it['options'])) {
            $copyRows[] = $base + [
                'vendor' => '-', 'brand' => '-', 'opt_status' => '-',
                'price' => 0.0, 'discount' => 0.0, 'tax_rate' => 0.0, 'tax' => 0.0, 'total' => 0.0,
                'tax_included' => false,
                'note' => '-', 'file' => '', 'selected' => false,
            ];
            continue;
        }

        foreach ($it['options'] as $opt) {
            $copyRows[] = $base + [
                'vendor'     => $opt['vendor'] !== '-' ? (string) $opt['vendor'] : (string) ($opt['label'] ?: 'Manual'),
                'brand'      => (string) ($opt['brand'] ?: '-'),
                'opt_status' => $opt['availability'] === '-' ? '-' : ucfirst(strtolower((string) $opt['availability']))
                                    . (strtolower((string) $opt['availability']) === 'indent' && !empty($opt['lead_time_days']) && $opt['lead_time_days'] !== '-'
                                        ? ' ' . $leadText($opt['lead_time_days'], $opt['lead_time_unit'] ?? 'hari') : ''),
                'price'      => (float) $opt['dpp'],
                'discount'   => (float) ($opt['discount_pct'] ?? 0),
                'tax_rate'   => (float) ($opt['tax_rate'] ?? 0),
                'tax'        => (float) ($opt['tax'] ?? 0),
                'total'      => (float) $opt['total_price'],
                'tax_included' => ! empty($opt['price_includes_tax']),
                'note'       => (string) ($opt['note'] ?: '-'),
                'file'       => !empty($opt['attachment']) ? (string) $opt['attachment']['name'] : '',
                'selected'   => !empty($opt['is_selected']),
            ];
        }
    }

    $copyMeta = [
        'number'   => (string) $request->request_number,
        'customer' => (string) ($request->customer->name ?? '-'),
        'vessel'   => (string) ($request->vessel->name ?? '-'),
        'date'     => \Illuminate\Support\Carbon::parse($today)->format('d/m/Y'),
        'rows'     => $copyRows,
    ];
@endphp

<script type="application/json" id="rfqCopyData">@json($copyMeta, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)</script>
<script>
(function () {
    var payload = JSON.parse(document.getElementById('rfqCopyData').textContent);
    var msg = document.getElementById('copyStatus');

    function say(text) {
        if (msg) { msg.textContent = text; }
    }

    function rupiah(n) {
        var v = Math.round(Number(n) || 0);
        return 'Rp ' + v.toString().replace(/\B(?=(\d{3})+(?!\d))/g, '.');
    }

    function clean(v) {
        return String(v === null || v === undefined ? '' : v).replace(/\s+/g, ' ').trim();
    }

    /* Tabel: tab-separated, angka tanpa pemisah ribuan supaya rapi di Excel. */
    function buildTable() {
        var head = ['No', 'Item', 'Kode', 'Spesifikasi', 'Qty', 'Satuan', 'Status Item', 'Lead Time',
                    'Vendor', 'Merek', 'Status Vendor', 'Harga Satuan', 'Diskon (%)', 'Pajak (%)', 'Nilai Pajak', 'Total (Qty)',
                    'Catatan', 'Lampiran'];
        var lines = [head.join('\t')];
        payload.rows.forEach(function (r) {
            var catatan = clean(r.note);
            if (r.tax_included) { catatan += ' [Termasuk PPN]'; }
            lines.push([
                r.no, clean(r.item), clean(r.code), clean(r.spec), r.qty, clean(r.unit),
                clean(r.status), clean(r.lead), clean(r.vendor), clean(r.brand), clean(r.opt_status),
                Math.round(Number(r.price) || 0), (Number(r.discount) || 0).toFixed(2), (Number(r.tax_rate) || 0).toFixed(2), Math.round(Number(r.tax) || 0),
                Math.round(Number(r.total) || 0), catatan, clean(r.file)
            ].join('\t'));
        });
        return lines.join('\r\n');
    }

    /* Teks bebas: enak dibaca saat ditempel ke WhatsApp / email. */
    function buildText() {
        var out = [];
        out.push('RFQ ' + payload.number);
        out.push('Customer : ' + payload.customer);
        out.push('Vessel   : ' + payload.vessel);
        out.push('Tanggal  : ' + payload.date);
        out.push('');

        var lastNo = null;
        payload.rows.forEach(function (r) {
            if (r.no !== lastNo) {
                if (lastNo !== null) { out.push(''); }
                out.push(r.no + '. ' + clean(r.item) + (r.code && r.code !== '-' ? ' [' + clean(r.code) + ']' : ''));
                if (r.spec && r.spec !== '-') { out.push('   Spesifikasi: ' + clean(r.spec)); }
                out.push('   Qty: ' + r.qty + ' ' + clean(r.unit)
                    + ' | Status: ' + clean(r.status)
                    + (r.lead ? ' | Lead time: ' + clean(r.lead) : ''));
                lastNo = r.no;
            }
            var line = '   - ' + clean(r.vendor) + ' | ' + clean(r.brand) + ' | ' + clean(r.opt_status)
                + ' | ' + rupiah(r.price);
            if (Number(r.discount) > 0) { line += ' - Diskon ' + (Number(r.discount) % 1 === 0 ? Number(r.discount) : Number(r.discount).toFixed(2)) + '%'; }
            if (Number(r.tax_rate) > 0) { line += ' + Pajak ' + (Number(r.tax_rate) % 1 === 0 ? Number(r.tax_rate) : Number(r.tax_rate).toFixed(2)) + '%'; }
            if (Number(r.tax) > 0) { line += ' (' + rupiah(r.tax) + ')'; }
            if (r.tax_included) { line += ' [Termasuk PPN]'; }
            line += ' | Total ' + rupiah(r.total);
            if (r.selected) { line = line.replace('   - ', '   - [DIPILIH] '); }
            out.push(line);
            if (r.note && r.note !== '-') { out.push('     Catatan: ' + clean(r.note)); }
            if (r.file) { out.push('     Lampiran: ' + clean(r.file)); }
        });
        return out.join('\n');
    }

    function legacyCopy(text) {
        var ta = document.createElement('textarea');
        ta.value = text;
        ta.setAttribute('readonly', '');
        ta.style.position = 'fixed';
        ta.style.left = '-9999px';
        document.body.appendChild(ta);
        ta.select();
        var ok = false;
        try { ok = document.execCommand('copy'); } catch (e) { ok = false; }
        document.body.removeChild(ta);
        return ok;
    }

    function copyText(text, okMessage) {
        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(text).then(function () {
                say(okMessage);
            }).catch(function () {
                say(legacyCopy(text) ? okMessage : 'Gagal menyalin. Blok teks lalu Ctrl+C.');
            });
            return;
        }
        say(legacyCopy(text) ? okMessage : 'Gagal menyalin. Blok teks lalu Ctrl+C.');
    }

    window.copyRfqText = function () {
        copyText(buildText(), 'Teks RFQ tersalin. Tempel ke WhatsApp/email.');
    };

    window.copyRfqTable = function () {
        copyText(buildTable(), 'Tabel tersalin. Tempel ke Excel (Ctrl+V).');
    };

    /* Salin gambar lampiran sebagai PNG ke clipboard. */
    window.copyImage = function (btn) {
        var box = btn.closest('.att-wrap');
        var img = box ? box.querySelector('.att-thumb') : null;
        if (!img) { say('Gambar lampiran tidak ditemukan.'); return; }

        var src = img.getAttribute('data-copy-src') || img.src;

        function fallback() {
            window.open(src, '_blank', 'noopener');
            say('Clipboard gambar diblokir. Gambar dibuka di tab baru, klik kanan lalu Copy image.');
        }

        if (!navigator.clipboard || !window.ClipboardItem || !window.createImageBitmap) {
            fallback();
            return;
        }

        fetch(src)
            .then(function (res) { return res.blob(); })
            .then(function (blob) { return createImageBitmap(blob); })
            .then(function (bmp) {
                var canvas = document.createElement('canvas');
                canvas.width = bmp.width;
                canvas.height = bmp.height;
                canvas.getContext('2d').drawImage(bmp, 0, 0);
                return new Promise(function (resolve) { canvas.toBlob(resolve, 'image/png'); });
            })
            .then(function (png) {
                if (!png) { throw new Error('encode-failed'); }
                return navigator.clipboard.write([new ClipboardItem({ 'image/png': png })]);
            })
            .then(function () { say('Gambar lampiran tersalin. Tempel ke Word/WhatsApp.'); })
            .catch(fallback);
    };
})();
</script>

</body>
</html>
