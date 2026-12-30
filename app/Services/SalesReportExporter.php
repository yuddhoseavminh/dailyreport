<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\SalesReport;
use App\Models\Setting;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Mpdf\Config\ConfigVariables;
use Mpdf\Config\FontVariables;
use Mpdf\Mpdf;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Entity\SheetView;
use OpenSpout\Writer\XLSX\Options;
use OpenSpout\Writer\XLSX\Options\PageMargin;
use OpenSpout\Writer\XLSX\Options\PageOrientation;
use OpenSpout\Writer\XLSX\Options\PageSetup;
use OpenSpout\Writer\XLSX\Options\PaperSize;
use OpenSpout\Writer\XLSX\Writer;

class SalesReportExporter
{
    private const MONTHS = [1 => 'មករា', 'កុម្ភៈ', 'មីនា', 'មេសា', 'ឧសភា', 'មិថុនា', 'កក្កដា', 'សីហា', 'កញ្ញា', 'តុលា', 'វិច្ឆិកា', 'ធ្នូ'];

    /** @param list<int>|null $branchIds */
    public function write(CarbonImmutable $month, ?array $branchIds): void
    {
        $month = $month->startOfMonth();
        $data = $this->records($month, $branchIds);
        $currencies = array_values(array_intersect(['USD', 'KHR'], $data->pluck('revenue_currency')->unique()->all())) ?: ['USD'];
        $scope = $branchIds === null ? 'គ្រប់សាខា' : Branch::withTrashed()->whereIn('id', $branchIds)->orderBy('name')->pluck('name')->implode(', ');
        $options = new Options(
            FALLBACK_STYLE: new Style(fontSize: 9),
            DEFAULT_ROW_HEIGHT: 16,
            pageMargin: new PageMargin(top: 0.25, right: 0.25, bottom: 0.25, left: 0.25, header: 0.1, footer: 0.1),
            pageSetup: new PageSetup(PageOrientation::PORTRAIT, PaperSize::A4, fitToHeight: 1, fitToWidth: 1),
        );
        $writer = new Writer($options);
        $writer->openToFile('php://output');

        try {
            $sheet = $writer->getCurrentSheet();
            $sheet->setName('Monthly sales');
            $comparisonColumns = 7 + 2 * count($currencies);
            $sheet->setColumnWidth(13, ...range(1, $comparisonColumns));
            $sheet->setColumnWidth(20, 1);
            $sheet->setColumnWidth(18, 2, ...range(3, 2 + count($currencies)));
            $sheet->setSheetView((new SheetView)->withFreezeRow(7)->withShowGridLines(false));
            $this->title($writer, $options, 0, $comparisonColumns, 'ចំណូលប្រចាំខែ '.$this->monthLabel($month), $scope);
            $writer->addRow(Row::fromValuesWithStyle([
                'កាលបរិច្ឆេទ', 'ចំនួនប៊ុងសរុបប្រចាំថ្ងៃ',
                ...array_map(fn (string $currency): string => 'ចំណូលលក់ប្រចាំថ្ងៃ ('.$currency.')', $currencies),
                'ចំនួនប៊ុង Online', 'ចំនួនប៊ុងក្នុងហាង',
            ], $this->headerStyle(), height: 34));

            $current = $data->filter(fn (SalesReport $row): bool => $row->report_date->format('Y-m') === $month->format('Y-m'));
            $days = $current->groupBy(fn (SalesReport $row): string => $row->report_date->format('Y-m-d'));
            for ($day = $month; $day->month === $month->month; $day = $day->addDay()) {
                $rows = $days->get($day->format('Y-m-d'), collect());
                $totals = $this->totals($rows, $currencies);
                $writer->addRow($this->dataRow([
                    $day->format('Y-m-d'),
                    ...($rows->isEmpty() ? array_fill(0, 3 + count($currencies), '') : $totals),
                ], range(2, 1 + count($currencies))));
            }

            $totals = $this->totals($current, $currencies);
            $writer->addRow($this->dataRow(['Total / សរុប', ...$totals], range(2, 1 + count($currencies)), true));
            $writer->addRow(Row::fromValues([]));
            $writer->addRow($this->dataRow(['Commission = '.number_format($totals[0]).' × 0.5', $totals[0] * 0.5], [1], true));
            $writer->addRow(Row::fromValues(['អត្រា Commission: 0.5 ក្នុងមួយប៊ុង។']));

            $writer->addRow(Row::fromValues([]));
            $writer->addRow(Row::fromValuesWithStyle(['តារាងប្រៀបធៀប ៣ ខែចុងក្រោយ'], new Style(fontBold: true, fontSize: 12, fontColor: '1E3A5F'), height: 24));
            $comparisonTitleRow = $month->daysInMonth + 12;
            $options->mergeCells(0, $comparisonTitleRow, $comparisonColumns - 1, $comparisonTitleRow, 0);
            $revenueHeaders = [];
            foreach ($currencies as $currency) {
                $revenueHeaders[] = 'ចំណូលសរុប ('.$currency.')';
                $revenueHeaders[] = 'កើន / ថយ ចំណូល ('.$currency.')';
            }
            $writer->addRow(Row::fromValuesWithStyle([
                'ខែ', 'ចំនួនប៊ុងសរុប', 'កើន / ថយ ប៊ុង', 'បម្រែបម្រួល (%)', ...$revenueHeaders,
                'ប៊ុង Online', 'ប៊ុងក្នុងហាង', 'ចំនួនថ្ងៃមានទិន្នន័យ',
            ], $this->headerStyle(), height: 34));

            $previous = null;
            for ($offset = 2; $offset >= 0; $offset--) {
                $period = $month->subMonths($offset);
                $rows = $data->filter(fn (SalesReport $row): bool => $row->report_date->format('Y-m') === $period->format('Y-m'));
                $values = $rows->isEmpty() ? null : $this->totals($rows, $currencies);
                $change = $values !== null && $previous !== null ? $values[0] - $previous[0] : '';
                $percent = $change !== '' && $previous[0] > 0 ? $change / $previous[0] * 100 : '';
                $revenues = [];
                foreach ($currencies as $index => $currency) {
                    $revenues[] = $values === null ? '' : $values[1 + $index];
                    $revenues[] = $values !== null && $previous !== null ? round($values[1 + $index] - $previous[1 + $index], 2) : '';
                }
                $writer->addRow($this->dataRow([
                    $this->monthLabel($period), $values[0] ?? '', $change, $percent, ...$revenues,
                    $values === null ? '' : $values[1 + count($currencies)],
                    $values === null ? '' : $values[2 + count($currencies)],
                    $rows->isEmpty() ? 'មិនទាន់មានទិន្នន័យ' : $rows->pluck('report_date')->map(fn ($date): string => $date->format('Y-m-d'))->unique()->count(),
                ], range(3, 3 + 2 * count($currencies)), false, [2, ...array_map(fn (int $index): int => 5 + 2 * $index, array_keys($currencies))]));
                $previous = $values;
            }
            $writer->addRow(Row::fromValues([]));
            $writer->addRow(Row::fromValues(['កើន / ថយ គឺធៀបនឹងខែមុន។ ខែមិនទាន់បញ្ចប់ ឬមានទិន្នន័យមិនពេញ អាចធ្វើឱ្យការប្រៀបធៀបខុសគ្នា។']));
            $writer->addRow(Row::fromValues(['ថ្ងៃគ្មានទិន្នន័យបង្ហាញជាចន្លោះទទេ។ ចំណូល USD និង KHR គណនាដាច់ដោយឡែក។']));
            $options->mergeCells(0, $month->daysInMonth + 18, $comparisonColumns - 1, $month->daysInMonth + 18, 0);
            $options->mergeCells(0, $month->daysInMonth + 19, $comparisonColumns - 1, $month->daysInMonth + 19, 0);
        } finally {
            $writer->close();
        }
    }

    /** @param list<int>|null $branchIds */
    public function pdf(CarbonImmutable $month, ?array $branchIds): string
    {
        $month = $month->startOfMonth();
        $data = $this->records($month, $branchIds);
        $currencies = array_values(array_intersect(['USD', 'KHR'], $data->pluck('revenue_currency')->unique()->all())) ?: ['USD'];
        $current = $data->filter(fn (SalesReport $row): bool => $row->report_date->format('Y-m') === $month->format('Y-m'));
        $grouped = $current->groupBy(fn (SalesReport $row): string => $row->report_date->format('Y-m-d'));
        $days = [];
        for ($day = $month; $day->month === $month->month; $day = $day->addDay()) {
            $rows = $grouped->get($day->format('Y-m-d'), collect());
            $days[] = ['date' => $day->format('d/m/Y'), 'values' => $rows->isEmpty() ? null : $this->totals($rows, $currencies)];
        }
        $comparison = [];
        $previous = null;
        for ($offset = 2; $offset >= 0; $offset--) {
            $period = $month->subMonths($offset);
            $rows = $data->filter(fn (SalesReport $row): bool => $row->report_date->format('Y-m') === $period->format('Y-m'));
            $values = $rows->isEmpty() ? null : $this->totals($rows, $currencies);
            $delta = $values !== null && $previous !== null ? $values[0] - $previous[0] : null;
            $revenues = [];
            foreach ($currencies as $index => $currency) {
                $revenues[] = [
                    'total' => $values[1 + $index] ?? null,
                    'delta' => $values !== null && $previous !== null ? round($values[1 + $index] - $previous[1 + $index], 2) : null,
                ];
            }
            $comparison[] = [
                'month' => $this->monthLabel($period), 'receipts' => $values[0] ?? null, 'delta' => $delta,
                'percent' => $delta !== null && $previous[0] > 0 ? $delta / $previous[0] * 100 : null,
                'revenues' => $revenues,
            ];
            $previous = $values;
        }
        $tempDir = storage_path('app/mpdf');
        if (! is_dir($tempDir)) {
            mkdir($tempDir, 0775, true);
        }
        $mpdf = new Mpdf([
            'mode' => 'utf-8', 'format' => 'A4',
            'margin_left' => 10, 'margin_right' => 10, 'margin_top' => 9, 'margin_bottom' => 9,
            'tempDir' => $tempDir,
            'fontDir' => [...(new ConfigVariables)->getDefaults()['fontDir'], resource_path('fonts')],
            'fontdata' => (new FontVariables)->getDefaults()['fontdata'] + [
                'notosans' => ['R' => 'NotoSans-Regular.ttf', 'B' => 'NotoSans-Bold.ttf'],
            ],
            'default_font' => 'notosans', 'autoScriptToLang' => true, 'autoLangToFont' => true,
        ]);
        $mpdf->SetTitle('Monthly sales '.$month->format('Y-m'));
        $mpdf->SetAuthor((string) Setting::get('company_name'));
        $mpdf->WriteHTML(view('exports.sales', [
            'company' => Setting::get('company_name'), 'month' => $this->monthLabel($month),
            'scope' => $branchIds === null ? null : Branch::withTrashed()->whereIn('id', $branchIds)->orderBy('name')->pluck('name')->implode(', '),
            'currencies' => $currencies, 'days' => $days, 'totals' => $this->totals($current, $currencies), 'comparison' => $comparison,
        ])->render());

        return $mpdf->Output('', 'S');
    }

    /**
     * @param  list<int>|null  $branchIds
     * @return Collection<int, SalesReport>
     */
    private function records(CarbonImmutable $month, ?array $branchIds): Collection
    {
        return SalesReport::query()
            ->whereBetween('report_date', [$month->subMonths(2)->format('Y-m-d'), $month->endOfMonth()->format('Y-m-d')])
            ->when($branchIds !== null, fn ($query) => $query->whereIn('branch_id', $branchIds))
            ->selectRaw('report_date, revenue_currency, SUM(total_receipts) as receipts, SUM(online_receipts) as online, SUM(sales_revenue) as revenue')
            ->groupBy('report_date', 'revenue_currency')->orderBy('report_date')->get();
    }

    /**
     * @param  Collection<int, SalesReport>  $rows
     * @param  list<string>  $currencies
     * @return list<int|float>
     */
    private function totals(Collection $rows, array $currencies): array
    {
        $receipts = (int) $rows->sum('receipts');
        $online = (int) $rows->sum('online');
        $revenue = array_map(fn (string $currency): float => round((float) $rows->where('revenue_currency', $currency)->sum('revenue'), 2), $currencies);

        return [$receipts, ...$revenue, $online, $receipts - $online];
    }

    private function monthLabel(CarbonImmutable $month): string
    {
        return self::MONTHS[$month->month].' ឆ្នាំ '.$month->year;
    }

    private function title(Writer $writer, Options $options, int $sheet, int $columns, string $title, string $scope): void
    {
        $writer->addRow(Row::fromValuesWithStyle([$title], new Style(fontBold: true, fontSize: 14, fontColor: '1E3A5F'), height: 26));
        $options->mergeCells(0, 1, $columns - 1, 1, $sheet);
        $writer->addRow(Row::fromValues(['សាខា: '.($scope ?: 'គ្មានសាខា')]));
        $options->mergeCells(0, 2, $columns - 1, 2, $sheet);
        $writer->addRow(Row::fromValues(['បង្កើតនៅ: '.now()->format('Y-m-d H:i')]));
        $writer->addRow(Row::fromValues(['+ កើន / − ថយ | ចំណូលតាមរូបិយប័ណ្ណដើម']));
        $writer->addRow(Row::fromValues([]));
    }

    private function headerStyle(): Style
    {
        return new Style(fontBold: true, fontColor: 'FFFFFF', backgroundColor: '1E3A5F', shouldWrapText: true);
    }

    /**
     * @param  list<string|int|float>  $values
     * @param  list<int>  $decimals
     * @param  list<int>  $changes
     */
    private function dataRow(array $values, array $decimals = [], bool $bold = false, array $changes = []): Row
    {
        $cells = [];
        foreach ($values as $index => $value) {
            $style = new Style(fontBold: $bold, backgroundColor: $bold ? 'EEF3FA' : null);
            if (is_int($value) || is_float($value)) {
                $format = in_array($index, $decimals, true) ? '#,##0.00' : '#,##0';
                if (in_array($index, $changes, true)) {
                    $format = '+'.$format.';-'.$format.';0';
                    $style = $style->withFontColor($value > 0 ? '067647' : ($value < 0 ? 'B42318' : '667085'));
                }
                $style = $style->withFormat($format);
            }
            $cells[] = Cell::fromValue($value, $style);
        }

        return new Row($cells, 16);
    }
}
