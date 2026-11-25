<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>RFQ {{ $request->request_number }}</title>
    <style>
        @page { size: A4 landscape; margin: 12mm 12mm 14mm 12mm; }
        * { box-sizing: border-box; }
        body {
            font-family: 'DejaVu Sans', Arial, sans-serif;
            font-size: 9px;
            color: #1a1a1a;
            margin: 0;
        }
        .header-table { width: 100%; border-collapse: collapse; margin-bottom: 8px; }
        .header-table td { vertical-align: top; padding: 0; }
        .company-name { font-size: 15px; font-weight: bold; letter-spacing: .3px; }
        .company-meta { font-size: 8px; color: #4a4a4a; line-height: 1.45; }
        .doc-title {
            font-size: 13px; font-weight: bold; text-align: right;
            text-transform: uppercase; letter-spacing: .4px;
        }
        .doc-sub { font-size: 8px; text-align: right; color: #555; }
        .doc-no { font-size: 10px; text-align: right; margin-top: 3px; font-weight: bold; }
        .rule { border-top: 2px solid #0F5C4D; margin: 6px 0 8px; }
        .meta-table { width: 100%; border-collapse: collapse; margin-bottom: 8px; }
        .meta-table td { padding: 2px 4px; font-size: 8.5px; vertical-align: top; }
        .meta-label { color: #555; width: 68px; }
        .meta-sep { width: 8px; color: #999; }

        .item { margin-bottom: 7px; page-break-inside: avoid; }
        .item-head { width: 100%; border-collapse: collapse; margin-bottom: 2px; }
        .item-head td { padding: 2px 4px; font-size: 8.5px; vertical-align: top; }
        .item-no {
            width: 18px; font-weight: bold; color: #0B4A3D;
        }
        .item-name { font-weight: bold; font-size: 9.5px; }
        .item-sub { color: #555; font-size: 8px; }
        .pill {
            display: inline-block; padding: 1px 6px; border-radius: 8px;
            font-size: 7.5px; font-weight: bold;
        }
        .pill-ready { background: #DDF0E8; color: #0B4A3D; border: 1px solid #A2D3C2; }
        .pill-indent { background: #FBE9CC; color: #6B3F05; border: 1px solid #E7C88F; }

        table.cmp { width: 100%; border-collapse: collapse; margin-left: 18px; }
        table.cmp th {
            background: #0F5C4D; color: #fff; font-size: 7.5px; font-weight: bold;
            padding: 3px 4px; border: 1px solid #0F5C4D; text-align: left;
            text-transform: uppercase; letter-spacing: .2px;
        }
        table.cmp td {
            font-size: 8px; padding: 3px 4px; border: 1px solid #cfd8d5;
            vertical-align: top;
        }
        table.cmp tr.alt td { background: #F7FAF9; }
        table.cmp tr.chosen td { background: #EAF5F0; font-weight: bold; }
        .num { text-align: right; white-space: nowrap; }
        .center { text-align: center; }
        .muted { color: #777; }
        .tag-sel {
            display: inline-block; font-size: 7px; font-weight: bold;
            background: #0F5C4D; color: #fff; padding: 0 4px; border-radius: 3px;
        }
        .att-thumb { max-width: 92px; max-height: 62px; border: 1px solid #cfd8d5; border-radius: 2px; }
        .att-file { font-size: 7px; color: #0B4A3D; font-weight: bold; word-break: break-all; }
        .empty-opt { font-size: 8px; color: #888; font-style: italic; padding: 3px 4px; }

        .sign-table { width: 100%; border-collapse: collapse; margin-top: 14px; page-break-inside: avoid; }
        .sign-table td { width: 33.33%; text-align: center; font-size: 8px; padding-top: 4px; }
        .sign-space { height: 42px; }
        .sign-line { border-top: 1px solid #333; margin: 0 18px; padding-top: 3px; font-weight: bold; }
        .sign-role { font-size: 7.5px; color: #666; }
        .footnote { margin-top: 8px; font-size: 7px; color: #777; line-height: 1.4; }
    </style>
</head>
<body>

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

<table class="meta-table">
    <tr>
        <td class="meta-label">Customer</td><td class="meta-sep">:</td>
        <td>{{ $request->customer->name ?? '-' }}</td>
        <td class="meta-label">Kapal / Vessel</td><td class="meta-sep">:</td>
        <td>{{ $request->vessel->name ?? $request->vessel_name_custom ?? '-' }}</td>
        <td class="meta-label">PIC</td><td class="meta-sep">:</td>
        <td>{{ $request->pic->name ?? '-' }}</td>
        <td class="meta-label">Tgl Request</td><td class="meta-sep">:</td>
        <td>{{ $request->request_date ? \Carbon\Carbon::parse($request->request_date)->isoFormat('D MMM Y') : '-' }}</td>
    </tr>
</table>

@forelse($items as $item)
    <div class="item">
        <table class="item-head">
            <tr>
                <td class="item-no">{{ $item['index'] }}.</td>
                <td>
                    <span class="item-name">{{ $item['item_name'] ?: '-' }}</span>
                    <span class="item-sub"> &nbsp;[{{ $item['item_code'] }}]</span>
                    @if($item['spec'])
                        <div class="item-sub">Spec: {{ $item['spec'] }}</div>
                    @endif
                    @if($item['remark'])
                        <div class="item-sub">Keterangan: {{ $item['remark'] }}</div>
                    @endif
                </td>
                <td style="width: 90px; text-align: right;">
                    <span class="item-sub">Qty</span><br>
                    <strong>{{ number_format((float) $item['qty'], 2, ',', '.') }} {{ $item['unit'] }}</strong>
                </td>
                <td style="width: 118px; text-align: right;">
                    <span class="pill {{ strtolower($item['availability']) === 'indent' ? 'pill-indent' : 'pill-ready' }}">
                        {{ ucfirst(strtolower($item['availability'])) }}
                    </span>
                    @if(strtolower($item['availability']) === 'indent' && !empty($item['lead_time']) && $item['lead_time'] !== '-')
                        <div class="item-sub">{{ $item['lead_time'] }} hari</div>
                    @endif
                </td>
            </tr>
        </table>

        @if(count($item['options']))
            <table class="cmp">
                <thead>
                    <tr>
                        <th style="width: 20%;">Vendor</th>
                        <th style="width: 12%;">Merek</th>
                        <th style="width: 14%;">Status</th>
                        <th style="width: 11%;" class="num">Harga Satuan</th>
                        <th style="width: 8%;" class="num">Pajak</th>
                        <th style="width: 12%;" class="num">Total (Qty)</th>
                        <th>Catatan</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($item['options'] as $i => $opt)
                        <tr class="{{ $opt['is_selected'] ? 'chosen' : ($i % 2 ? 'alt' : '') }}">
                            <td>
                                {{ $opt['vendor'] !== '-' ? $opt['vendor'] : ($opt['label'] ?: 'Manual') }}
                                @if($opt['is_selected'])<span class="tag-sel">DIPILIH</span>@endif
                            </td>
                            <td>{{ $opt['brand'] }}</td>
                            <td>
                                @php
                                    $av = $opt['availability'] === '-' ? '-' : ucfirst(strtolower($opt['availability']));
                                    $lt = $opt['lead_time_days'] !== '-' && !empty($opt['lead_time_days']) ? ' - ' . $opt['lead_time_days'] . ' hr' : '';
                                @endphp
                                {{ $av }}{{ strtolower($opt['availability']) === 'indent' ? $lt : '' }}
                            </td>
                            <td class="num">{{ number_format((float) $opt['dpp'], 0, ',', '.') }}</td>
                            <td class="num">
                                @if((float) $opt['tax_rate'] > 0)
                                    {{ rtrim(rtrim(number_format((float) $opt['tax_rate'] * 100, 2, ',', '.'), '0'), ',') }}%
                                @else
                                    -
                                @endif
                            </td>
                            <td class="num">{{ number_format((float) $opt['total_price'], 0, ',', '.') }}</td>
                            <td>
                                {{ $opt['note'] }}
                                @if(!empty($opt['attachment']))
                                    <div style="margin-top:3px;">
                                        @if($opt['attachment']['is_image'] && !empty($opt['attachment']['data_uri']))
                                            <img class="att-thumb" src="{{ $opt['attachment']['data_uri'] }}" alt="{{ $opt['attachment']['name'] }}">
                                        @else
                                            <div class="att-file">Lampiran: {{ $opt['attachment']['name'] }} ({{ strtoupper($opt['attachment']['extension']) }})</div>
                                        @endif
                                    </div>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @else
            <div class="empty-opt" style="margin-left:18px;">Belum ada opsi harga vendor untuk item ini.</div>
        @endif
    </div>
@empty
    <p class="muted">Tidak ada item pada request ini.</p>
@endforelse

@if($request->notes)
    <div style="margin-top: 8px; font-size: 8.5px;">
        <strong>Catatan Request:</strong> {{ $request->notes }}
    </div>
@endif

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
            <div class="sign-line">Admin Procurement</div>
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

</body>
</html>
