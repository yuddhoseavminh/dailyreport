@php
    use App\Support\ReportLabels as L;
    $fmt = fn ($n) => (float) $n == 0.0 ? '–' : rtrim(rtrim(number_format((float) $n, 2), '0'), '.');
    $monthly = $summary['type'] !== 'DAILY';
    $titleKey = L::titleKey($summary['type']);
    $from = \Carbon\CarbonImmutable::parse($summary['from']);
    $to = \Carbon\CarbonImmutable::parse($summary['to']);
    $period = $monthly ? $from->format('d M Y').' – '.$to->format('d M Y') : $from->format('l, d M Y');
    $qty = ['purchased', 'free_from_purchase', 'free_external', 'total_free', 'total'];
    $pill = ['APPROVED' => 'ok', 'PARTIAL' => 'warn', 'PENDING' => 'warn', 'REJECTED' => 'bad', 'MISSING' => 'bad'];
    // Header labels: inline colours because mPDF does not apply nested selectors reliably.
    $label = fn ($key) => e(L::en($key)).'<br><span style="color: #C9D6E8; font-size: 7.5pt; font-weight: normal;">'.e(L::km($key)).'</span>';
@endphp
<html>
<head>
<meta charset="utf-8">
<style>
    body { font-family: notosans; font-size: 9pt; color: #101828; line-height: 1.35; }
    table { border-collapse: collapse; width: 100%; }
    .muted { color: #667085; }
    .km { color: #475467; font-size: 8pt; }
    .head td { vertical-align: top; padding: 0; }
    .company { font-size: 9pt; font-weight: bold; color: #1E3A5F; letter-spacing: 1px; text-transform: uppercase; }
    .title { font-size: 20pt; font-weight: bold; color: #101828; padding-top: 2px; }
    .title-km { font-size: 13pt; font-weight: bold; color: #1E3A5F; }
    .meta td { padding: 2px 0 2px 12px; font-size: 8.5pt; text-align: right; }
    .meta .k { color: #667085; }
    .rule { border-bottom: 2px solid #1E3A5F; height: 1px; margin: 10px 0 12px; }

    .kpi-cell { width: 20%; padding: 9px 12px; border: 1px solid #DDE3EA; vertical-align: top; }
    .kpi-total { width: 20%; padding: 9px 12px; border: 1px solid #1E3A5F; background-color: #1E3A5F; vertical-align: top; }

    h2 { font-size: 10.5pt; color: #1E3A5F; margin: 16px 0 6px; }
    h2 .km { font-size: 9.5pt; color: #1E3A5F; font-weight: bold; }

    .grid th { background-color: #1E3A5F; color: #FFFFFF; font-size: 8pt; font-weight: bold; padding: 5px 7px; text-align: left; vertical-align: bottom; }
    .grid td { padding: 5px 7px; border-bottom: 1px solid #E6EAF0; vertical-align: middle; }
    .grid .num { text-align: right; }
    .grid .branch td { background-color: #EEF3FA; border-bottom: 1px solid #C9D6E8; font-weight: bold; color: #1E3A5F; padding: 6px 7px; }
    .grid .subtotal td { background-color: #F5F7FA; font-weight: bold; border-top: 1px solid #B8C4D4; }
    .grid .grand td { background-color: #1E3A5F; color: #FFFFFF; font-weight: bold; padding: 7px; }
    .grid .zebra td { background-color: #FAFBFC; }
    .grid .empty td { color: #667085; font-style: italic; }
    .code { color: #667085; font-size: 7.5pt; }

    .pill { font-size: 7.5pt; font-weight: bold; padding: 1px 6px; }
    .ok { background-color: #E7F6EC; color: #067647; }
    .warn { background-color: #FEF3E2; color: #B54708; }
    .bad { background-color: #FEE9E7; color: #B42318; }

    .alert { background-color: #FEF3F2; border: 1px solid #FECDCA; color: #B42318; padding: 7px 10px; margin-top: 8px; font-size: 8.5pt; }
    .note { margin-top: 12px; font-size: 8pt; color: #667085; }
</style>
</head>
<body>

<table class="head">
    <tr>
        <td style="width: 62%">
            <div class="company">{{ $company }}</div>
            <div class="title">{{ L::en($titleKey) }}</div>
            <div class="title-km">{{ L::km($titleKey) }}</div>
        </td>
        <td>
            <table class="meta">
                <tr><td class="k">{{ L::en('period') }} / {{ L::km('period') }}</td><td><b>{{ $period }}</b></td></tr>
                <tr><td class="k">{{ L::en('branch_scope') }} / {{ L::km('branch_scope') }}</td><td><b>{{ $scope }}</b></td></tr>
                <tr><td class="k">{{ L::en('generated') }} / {{ L::km('generated') }}</td><td>{{ now()->format('d M Y, H:i') }}</td></tr>
            </table>
        </td>
    </tr>
</table>
<div class="rule"></div>

{{-- Headline totals --}}
<table class="kpi">
    <tr>
        @foreach ($qty as $k)
            @php $inv = $k === 'total'; @endphp
            <td class="{{ $inv ? 'kpi-total' : 'kpi-cell' }}">
                <div style="font-size: 8pt; color: {{ $inv ? '#DCE6F2' : '#475467' }};">{{ L::en($k) }}</div>
                <div style="font-size: 8pt; color: {{ $inv ? '#DCE6F2' : '#667085' }};">{{ L::km($k) }}</div>
                <div style="font-size: 18pt; font-weight: bold; padding-top: 4px; color: {{ $inv ? '#FFFFFF' : '#101828' }};">{{ $fmt($summary['totals'][$k]) }}</div>
            </td>
        @endforeach
    </tr>
</table>

{{-- Branch status --}}
<h2>{{ L::en('status_title') }} &nbsp;·&nbsp; <span class="km">{{ L::km('status_title') }}</span></h2>
<table class="grid">
    <thead>
        <tr>
            {{-- Widths always add up to 100%; monthly reports have one extra column. --}}
            @php $w = $monthly ? [22, 18, 9, 9, 9, 7, 14, 12] : [24, 20, 10, 10, 10, 8, 18]; @endphp
            <th style="width: {{ $w[0] }}%">{!! $label('branch') !!}</th>
            <th style="width: {{ $w[1] }}%">{!! $label('status') !!}</th>
            <th class="num" style="width: {{ $w[2] }}%">{!! $label('approved') !!}</th>
            <th class="num" style="width: {{ $w[3] }}%">{!! $label('pending') !!}</th>
            <th class="num" style="width: {{ $w[4] }}%">{!! $label('rejected') !!}</th>
            <th class="num" style="width: {{ $w[5] }}%">{!! $label('draft') !!}</th>
            <th class="num" style="width: {{ $w[6] }}%">{!! $label('pending_qty') !!}</th>
            @if ($monthly)<th class="num" style="width: {{ $w[7] }}%">{!! $label('reported_days') !!}</th>@endif
        </tr>
    </thead>
    <tbody>
        @foreach ($summary['branches'] as $b)
            <tr>
                <td><b>{{ $b['branch_name'] }}</b>@if ($b['branch_name_km'])<br><span class="km">{{ $b['branch_name_km'] }}</span>@endif</td>
                <td><span class="pill {{ $pill[$b['status']] ?? 'bad' }}">{{ L::en('status_'.$b['status']) }} · {{ L::km('status_'.$b['status']) }}</span></td>
                <td class="num">{{ $b['report_counts']['approved'] }}</td>
                <td class="num">{{ $b['report_counts']['pending'] }}</td>
                <td class="num">{{ $b['report_counts']['rejected'] }}</td>
                <td class="num muted">{{ $b['report_counts']['draft'] }}</td>
                <td class="num">{{ $fmt($b['pending_quantity']) }}</td>
                @if ($monthly)<td class="num">{{ $b['reported_days'] }} / {{ $b['expected_days'] }}</td>@endif
            </tr>
        @endforeach
    </tbody>
</table>

@if (count($summary['status_summary']['missing_branches']))
    <div class="alert">
        <b>{{ L::en('missing_branches') }} / {{ L::km('missing_branches') }}:</b>
        {{ implode(', ', $summary['status_summary']['missing_branches']) }}
    </div>
@endif

{{-- Detail: Branch → Brand → Product --}}
<h2>{{ L::en('detail_title') }} &nbsp;·&nbsp; <span class="km">{{ L::km('detail_title') }}</span></h2>
<table class="grid">
    <thead>
        <tr>
            <th style="width: 4%">{!! $label('no') !!}</th>
            <th style="width: 15%">{!! $label('brand') !!}</th>
            <th>{!! $label('product') !!}</th>
            <th style="width: 6%">{!! $label('unit') !!}</th>
            @foreach ($qty as $k)
                <th class="num" style="width: 10%">{!! $label($k) !!}</th>
            @endforeach
        </tr>
    </thead>
    <tbody>
        @php $no = 0; @endphp
        @foreach ($summary['branches'] as $b)
            <tr class="branch">
                <td colspan="9">
                    {{ $b['branch_name'] }}@if ($b['branch_name_km']) &nbsp;·&nbsp; {{ $b['branch_name_km'] }}@endif
                    &nbsp;&nbsp;<span class="pill {{ $pill[$b['status']] ?? 'bad' }}">{{ L::en('status_'.$b['status']) }} · {{ L::km('status_'.$b['status']) }}</span>
                </td>
            </tr>
            @if (! count($b['rows']))
                <tr class="empty"><td></td><td colspan="8">{{ L::en('no_data') }} · {{ L::km('no_data') }}</td></tr>
            @else
                @foreach ($b['rows'] as $i => $r)
                    <tr class="{{ $i % 2 ? 'zebra' : '' }}">
                        <td class="muted">{{ ++$no }}</td>
                        <td>{{ $i > 0 && $b['rows'][$i - 1]['brand_name'] === $r['brand_name'] ? '' : $r['brand_name'] }}</td>
                        <td>{{ $r['product_name'] }} <span class="code">{{ $r['product_code'] }}</span></td>
                        <td class="muted">{{ $r['unit_name'] }}</td>
                        @foreach ($qty as $k)
                            <td class="num"@if ($k === 'total') style="font-weight: bold"@endif>{{ $fmt($r[$k]) }}</td>
                        @endforeach
                    </tr>
                @endforeach
                <tr class="subtotal">
                    <td></td>
                    <td colspan="3">{{ L::en('total') }} / {{ L::km('total') }} — {{ $b['branch_name'] }}</td>
                    @foreach ($qty as $k)
                        <td class="num">{{ $fmt($b['totals'][$k]) }}</td>
                    @endforeach
                </tr>
            @endif
        @endforeach
        <tr class="grand">
            <td></td>
            <td colspan="3">{{ L::en('grand_total') }} / {{ L::km('grand_total') }}</td>
            @foreach ($qty as $k)
                <td class="num">{{ $fmt($summary['totals'][$k]) }}</td>
            @endforeach
        </tr>
    </tbody>
</table>

<div class="note">{{ L::en('note') }} &nbsp; {{ L::km('note') }}</div>

</body>
</html>
