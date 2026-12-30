@php
    $number = fn ($value, int $decimals = 0): string => $value === null ? '—' : number_format((float) $value, $decimals);
    $signed = fn ($value, int $decimals = 0): string => $value === null ? '—' : (($value > 0 ? '+' : '').number_format((float) $value, $decimals));
    $tone = fn ($value): string => $value > 0 ? '#087F5B' : ($value < 0 ? '#C53030' : '#718096');
@endphp
<!DOCTYPE html>
<html lang="km">
<head>
    <meta charset="utf-8">
    <style>
        body { font-family: notosans; color: #233044; font-size: 8pt; line-height: 1.25; }
        table { border-collapse: collapse; width: 100%; }
        .heading td { padding: 0; vertical-align: top; }
        .brand { font-size: 9pt; font-weight: bold; color: #128477; }
        h1 { font-size: 16pt; color: #17354D; margin: 3pt 0 2pt; }
        .meta { font-size: 7pt; color: #708090; }
        .rule { border-bottom: 2px solid #128477; margin: 7pt 0; }
        .section { font-size: 9pt; color: #17354D; font-weight: bold; margin: 7pt 0 4pt; }
        .grid th { background-color: #17354D; color: #FFFFFF; font-size: 7.5pt; padding: 5pt 4pt; text-align: right; }
        .grid td { border-bottom: 0.5px solid #E0E7EE; padding: 2pt 5pt; text-align: right; font-size: 7.5pt; }
        .grid .date { text-align: left; color: #536576; }
        .grid .stripe td { background-color: #F4F7FA; }
        .grid .total td { background-color: #E7F3F0; color: #17354D; font-weight: bold; padding: 5pt; border-top: 1px solid #128477; }
        .commission { background-color: #17354D; color: #FFFFFF; padding: 7pt 10pt; margin: 7pt 0; font-size: 10pt; }
        .comparison th { font-size: 7pt; padding: 4pt 3pt; }
        .comparison td { padding: 5pt 3pt; font-size: 7pt; }
        .note { font-size: 6.5pt; color: #708090; margin-top: 5pt; }
        .footer { border-top: 0.5px solid #D8E2EB; margin-top: 8pt; padding-top: 4pt; font-size: 6.5pt; color: #708090; text-align: right; }
    </style>
</head>
<body>
    <table class="heading"><tr>
        <td style="width: 73%">
            <div class="brand">{{ $company ?: 'KneaYerng' }}</div>
            <h1>ចំណូលប្រចាំខែ {{ $month }}</h1>
            <div class="meta">សាខា៖ {{ $scope ?? 'គ្រប់សាខា' }}</div>
        </td>
        <td style="text-align: right">
            <div class="brand">MONTHLY SALES</div>
            <div class="meta">{{ now()->format('d/m/Y H:i') }}</div>
            <div class="meta">របាយការណ៍ប្រចាំខែ</div>
        </td>
    </tr></table>
    <div class="rule"></div>
    <table class="grid">
        <thead><tr>
            <th style="text-align: left; width: 17%">កាលបរិច្ឆេទ</th>
            <th>ចំនួនប៊ុងសរុប<br>ប្រចាំថ្ងៃ</th>
            @foreach ($currencies as $currency)
                <th>ចំណូលលក់ប្រចាំថ្ងៃ<br>({{ $currency }})</th>
            @endforeach
            <th>ចំនួនប៊ុង<br>Online</th>
            <th>ចំនួនប៊ុង<br>ក្នុងហាង</th>
        </tr></thead>
        <tbody>
            @foreach ($days as $day)
                <tr class="{{ $loop->even ? 'stripe' : '' }}">
                    <td class="date">{{ $day['date'] }}</td>
                    <td>{{ $number($day['values'][0] ?? null) }}</td>
                    @foreach ($currencies as $index => $currency)
                        <td>{{ $number($day['values'][1 + $index] ?? null, 2) }}</td>
                    @endforeach
                    <td>{{ $number($day['values'][1 + count($currencies)] ?? null) }}</td>
                    <td>{{ $number($day['values'][2 + count($currencies)] ?? null) }}</td>
                </tr>
            @endforeach
            <tr class="total">
                <td style="text-align: left">Total / សរុប</td>
                <td>{{ $number($totals[0]) }}</td>
                @foreach ($currencies as $index => $currency)
                    <td>{{ $number($totals[1 + $index], 2) }}</td>
                @endforeach
                <td>{{ $number($totals[1 + count($currencies)]) }}</td>
                <td>{{ $number($totals[2 + count($currencies)]) }}</td>
            </tr>
        </tbody>
    </table>
    <div class="commission">Commission = {{ $number($totals[0]) }} × 0.5 = <b>{{ $number($totals[0] * 0.5, 2) }}</b></div>
    <div class="section">តារាងប្រៀបធៀប ៣ ខែចុងក្រោយ</div>
    <table class="grid comparison">
        <thead><tr>
            <th style="text-align: left; width: 22%">ខែ</th>
            <th>ប៊ុងសរុប</th>
            <th>កើន / ថយ<br>ប៊ុង</th>
            <th>បម្រែបម្រួល<br>(%)</th>
            @foreach ($currencies as $currency)
                <th>ចំណូលសរុប<br>({{ $currency }})</th>
                <th>កើន / ថយ<br>({{ $currency }})</th>
            @endforeach
        </tr></thead>
        <tbody>
            @foreach ($comparison as $period)
                <tr class="{{ $loop->even ? 'stripe' : '' }}">
                    <td class="date">{{ $period['month'] }}</td>
                    <td>{{ $number($period['receipts']) }}</td>
                    <td style="color: {{ $tone($period['delta']) }}">{{ $signed($period['delta']) }}</td>
                    <td style="color: {{ $tone($period['percent']) }}">{{ $signed($period['percent'], 1) }}</td>
                    @foreach ($period['revenues'] as $revenue)
                        <td>{{ $number($revenue['total'], 2) }}</td>
                        <td style="color: {{ $tone($revenue['delta']) }}">{{ $signed($revenue['delta'], 2) }}</td>
                    @endforeach
                </tr>
            @endforeach
        </tbody>
    </table>
    <div class="note">+ កើន / − ថយ ធៀបនឹងខែមុន។ ខែដែលមានទិន្នន័យមិនពេញ អាចធ្វើឱ្យការប្រៀបធៀបខុសគ្នា។<br>— គ្មានទិន្នន័យ។ ចំណូល USD និង KHR គណនាដាច់ដោយឡែក។</div>
    <div class="footer">{{ $company ?: 'KneaYerng' }} · {{ now()->format('d/m/Y') }} · របាយការណ៍ចំណូលប្រចាំខែ</div>
</body>
</html>
