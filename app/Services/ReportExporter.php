<?php

namespace App\Services;

use App\Models\Setting;
use App\Support\ReportLabels as L;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Mpdf\Config\ConfigVariables;
use Mpdf\Config\FontVariables;
use Mpdf\Mpdf;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Border;
use OpenSpout\Common\Entity\Style\BorderName;
use OpenSpout\Common\Entity\Style\BorderPart;
use OpenSpout\Common\Entity\Style\BorderWidth;
use OpenSpout\Common\Entity\Style\CellAlignment;
use OpenSpout\Common\Entity\Style\CellVerticalAlignment;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Entity\SheetView;
use OpenSpout\Writer\XLSX\Options;
use OpenSpout\Writer\XLSX\Writer;

/**
 * Renders aggregated summaries (from ReportAggregator) to bilingual (English + Khmer)
 * Excel and PDF files on the local disk and returns their absolute paths.
 */
class ReportExporter
{
    private const NAVY = '1E3A5F';

    private const LIGHT = 'EEF3FA';

    private const SUBTLE = 'F5F7FA';

    private const LINE = 'DDE3EA';

    private const MUTED = '667085';

    /** Quantity columns, in display order. */
    private const QTY = ['purchased', 'free_from_purchase', 'free_external', 'total_free', 'total'];

    /** English file title, used for file names and Telegram captions. */
    public function title(array $summary, ?string $branchName = null): string
    {
        return trim(Setting::get('company_name').' '.L::en(L::titleKey($summary['type'])).' '.$summary['period'].($branchName ? ' - '.$branchName : ''));
    }

    public function excel(array $summary, ?string $title = null): string
    {
        $path = $this->path($summary, $title ?? $this->title($summary), 'xlsx');
        $cols = 10; // No, Brand, Product, Code, Unit + 5 quantity columns

        $options = new Options;
        $writer = new Writer($options);
        $writer->openToFile($path);

        // ---- Sheet 1: detail by Branch → Brand → Product --------------------------------
        $sheet = $writer->getCurrentSheet();
        $sheet->setName('Report');
        $sheet->setColumnWidth(6, 1);
        $sheet->setColumnWidth(20, 2);
        $sheet->setColumnWidth(34, 3);
        $sheet->setColumnWidth(14, 4);
        $sheet->setColumnWidth(9, 5);
        $sheet->setColumnWidth(15, 6, 7, 8, 9, 10);
        $row = $this->excelHeader($writer, $options, $summary, $cols, 0);

        $writer->addRow($this->headerRow(['no', 'brand', 'product', 'code', 'unit', ...self::QTY]));
        $headerRow = ++$row;
        $sheet->setSheetView((new SheetView)->withFreezeRow($headerRow + 1)->withShowGridLines(false));

        $no = 0;
        foreach ($summary['branches'] as $branch) {
            $writer->addRow(Row::fromValuesWithStyle([$this->branchLabel($branch)], $this->style(bold: true, fill: self::LIGHT, color: self::NAVY)));
            $options->mergeCells(0, ++$row, $cols - 1, $row, 0);

            if ($branch['rows'] === []) {
                $writer->addRow(Row::fromValuesWithStyle(['', L::both('no_data')], $this->style(italic: true, color: self::MUTED)));
                $options->mergeCells(1, ++$row, $cols - 1, $row, 0);

                continue;
            }

            $previousBrand = null;
            foreach ($branch['rows'] as $r) {
                $writer->addRow($this->dataRow([
                    ++$no,
                    $r['brand_name'] === $previousBrand ? '' : $r['brand_name'],
                    $r['product_name'], $r['product_code'], $r['unit_name'],
                    ...array_map(fn ($k) => $r[$k], self::QTY),
                ], textColumns: 5));
                $previousBrand = $r['brand_name'];
                $row++;
            }

            $writer->addRow($this->totalRow(['', '', L::both('total'), '', '', ...array_map(fn ($k) => $branch['totals'][$k], self::QTY)], self::SUBTLE, self::NAVY));
            $row++;
        }

        $writer->addRow($this->totalRow(['', '', L::both('grand_total'), '', '', ...array_map(fn ($k) => $summary['totals'][$k], self::QTY)], self::NAVY, 'FFFFFF'));

        // ---- Sheet 2: branch report status -------------------------------------------------
        $monthly = $summary['type'] !== 'DAILY';
        $statusCols = $monthly ? 9 : 7;
        $statusSheet = $writer->addNewSheetAndMakeItCurrent()->setName('Branch status');
        $statusSheet->setColumnWidth(34, 1);
        $statusSheet->setColumnWidth(26, 2);
        $statusSheet->setColumnWidth(13, 3, 4, 5, 6);
        $statusSheet->setColumnWidth(18, 7);
        $statusSheet->setColumnWidth(16, 8);
        $statusSheet->setColumnWidth(24, 9);
        $row = $this->excelHeader($writer, $options, $summary, $statusCols, 1);

        $keys = ['branch', 'status', 'approved', 'pending', 'rejected', 'draft', 'pending_qty'];
        if ($monthly) {
            array_push($keys, 'reported_days', 'missing_days');
        }
        $writer->addRow($this->headerRow($keys));
        $row++;
        $statusSheet->setSheetView((new SheetView)->withFreezeRow($row + 1)->withShowGridLines(false));

        foreach ($summary['branches'] as $b) {
            $c = $b['report_counts'];
            $values = [
                $b['branch_name'].($b['branch_name_km'] ? ' · '.$b['branch_name_km'] : ''),
                L::both('status_'.$b['status']),
                $c['approved'], $c['pending'], $c['rejected'], $c['draft'], $b['pending_quantity'],
            ];
            if ($monthly) {
                array_push($values, $b['reported_days'].' / '.$b['expected_days'], implode(', ', array_map(fn ($d) => substr($d, 8, 2), $b['missing_days'])) ?: '-');
            }
            $writer->addRow($this->dataRow($values, textColumns: 2, statusColor: $this->statusColor($b['status'])));
        }

        if ($summary['status_summary']['missing_branches'] !== []) {
            $writer->addRow(Row::fromValues([]));
            $writer->addRow(Row::fromValuesWithStyle(
                [L::both('missing_branches').': '.implode(', ', $summary['status_summary']['missing_branches'])],
                $this->style(bold: true, color: 'B42318'),
            ));
        }

        $writer->close();

        return $path;
    }

    public function pdf(array $summary, ?string $title = null): string
    {
        $path = $this->path($summary, $title ?? $this->title($summary), 'pdf');
        $tempDir = storage_path('app/mpdf');
        is_dir($tempDir) || mkdir($tempDir, 0775, true);

        $fontDirs = (new ConfigVariables)->getDefaults()['fontDir'];
        $fontData = (new FontVariables)->getDefaults()['fontdata'];

        $mpdf = new Mpdf([
            'mode' => 'utf-8',
            'format' => 'A4-L',
            'margin_left' => 12,
            'margin_right' => 12,
            'margin_top' => 12,
            'margin_bottom' => 16,
            'margin_footer' => 7,
            'tempDir' => $tempDir,
            'fontDir' => [...$fontDirs, resource_path('fonts')],
            'fontdata' => $fontData + [
                'notosans' => ['R' => 'NotoSans-Regular.ttf', 'B' => 'NotoSans-Bold.ttf'],
            ],
            'default_font' => 'notosans',
            // Khmer runs are detected automatically and set in mPDF's bundled Khmer OS font with OpenType shaping.
            'autoScriptToLang' => true,
            'autoLangToFont' => true,
        ]);
        $mpdf->SetTitle($title ?? $this->title($summary));
        $mpdf->SetAuthor((string) Setting::get('company_name'));
        $mpdf->SetHTMLFooter(view('exports.summary-footer', ['company' => Setting::get('company_name')])->render());
        $mpdf->WriteHTML(view('exports.summary', [
            'summary' => $summary,
            'company' => Setting::get('company_name'),
            'scope' => $this->scope($summary),
        ])->render());
        $mpdf->Output($path, 'F');

        return $path;
    }

    /** Title block shared by both sheets. Returns the last row number written. */
    private function excelHeader(Writer $writer, Options $options, array $summary, int $cols, int $sheet): int
    {
        $lines = [
            [Setting::get('company_name'), $this->style(bold: true, size: 16, color: self::NAVY)],
            [L::en(L::titleKey($summary['type'])), $this->style(bold: true, size: 13)],
            [L::km(L::titleKey($summary['type'])), $this->style(bold: true, size: 12, color: self::NAVY)],
            [sprintf('%s: %s   ·   %s: %s   ·   %s: %s',
                L::both('period'), $this->periodText($summary),
                L::both('branch_scope'), $this->scope($summary),
                L::both('generated'), now()->format('d M Y H:i')), $this->style(color: self::MUTED)],
            [L::en('note').'  '.L::km('note'), $this->style(italic: true, color: self::MUTED, size: 9)],
        ];

        foreach ($lines as $i => [$text, $style]) {
            $writer->addRow(Row::fromValuesWithStyle([$text], $style, height: $i === 0 ? 26 : 20));
            $options->mergeCells(0, $i + 1, $cols - 1, $i + 1, $sheet);
        }
        $writer->addRow(Row::fromValues([]));

        return count($lines) + 1;
    }

    private function headerRow(array $keys): Row
    {
        $style = $this->style(bold: true, color: 'FFFFFF', fill: self::NAVY, wrap: true, size: 10, align: CellAlignment::CENTER);

        return Row::fromValuesWithStyle(array_map(fn ($k) => L::en($k)."\n".L::km($k), $keys), $style, height: 34);
    }

    /** @param list<mixed> $values first $textColumns are text, the rest numbers */
    private function dataRow(array $values, int $textColumns, ?string $statusColor = null): Row
    {
        $border = new Border(new BorderPart(BorderName::BOTTOM, self::LINE, BorderWidth::THIN));
        $cells = [];
        foreach ($values as $i => $value) {
            $isNumber = $i >= $textColumns || $i === 0 && is_int($value);
            $style = $this->style(border: $border, align: $isNumber ? CellAlignment::RIGHT : CellAlignment::LEFT, color: $i === 1 && $statusColor ? $statusColor : null, bold: $i === 1 && (bool) $statusColor);
            if ($isNumber && is_numeric($value)) {
                $style = $style->withFormat($this->numberFormat($value));
            }
            $cells[] = Cell::fromValue($value, $style);
        }

        return new Row($cells, 20);
    }

    private function totalRow(array $values, string $fill, string $color): Row
    {
        $border = new Border(new BorderPart(BorderName::TOP, $color === 'FFFFFF' ? self::NAVY : 'B8C4D4', BorderWidth::THIN));
        $cells = [];
        foreach ($values as $i => $value) {
            $style = $this->style(bold: true, fill: $fill, color: $color, border: $border, align: $i >= 5 ? CellAlignment::RIGHT : CellAlignment::LEFT);
            $cells[] = Cell::fromValue($value, is_numeric($value) && $i >= 5 ? $style->withFormat($this->numberFormat($value)) : $style);
        }

        return new Row($cells, 22);
    }

    private function style(
        bool $bold = false,
        bool $italic = false,
        int $size = 10,
        ?string $color = null,
        ?string $fill = null,
        ?Border $border = null,
        bool $wrap = false,
        ?CellAlignment $align = null,
    ): Style {
        return new Style(
            fontBold: $bold,
            fontItalic: $italic,
            fontSize: $size,
            fontColor: $color ?? '101828',
            fontName: 'Calibri',
            cellAlignment: $align,
            cellVerticalAlignment: CellVerticalAlignment::CENTER,
            shouldWrapText: $wrap ?: null,
            border: $border,
            backgroundColor: $fill,
        );
    }

    /** Whole numbers without decimals; zero shown as a dash to keep tables quiet. */
    private function numberFormat(int|float|string $value): string
    {
        return fmod((float) $value, 1.0) === 0.0 ? '#,##0;-#,##0;"-"' : '#,##0.00;-#,##0.00;"-"';
    }

    private function statusColor(string $status): string
    {
        return match ($status) {
            'APPROVED' => '067647',
            'PARTIAL', 'PENDING' => 'B54708',
            default => 'B42318',
        };
    }

    private function branchLabel(array $branch): string
    {
        return $branch['branch_name']
            .($branch['branch_name_km'] ? '  ·  '.$branch['branch_name_km'] : '')
            .'      '.L::both('status_'.$branch['status']);
    }

    private function scope(array $summary): string
    {
        $branches = $summary['branches'];
        if (count($branches) === 1) {
            return $branches[0]['branch_name'].($branches[0]['branch_name_km'] ? ' · '.$branches[0]['branch_name_km'] : '');
        }

        return L::both('all_branches');
    }

    private function periodText(array $summary): string
    {
        $from = CarbonImmutable::parse($summary['from']);
        $to = CarbonImmutable::parse($summary['to']);

        return $summary['type'] === 'DAILY' ? $from->format('d M Y') : $from->format('d M Y').' – '.$to->format('d M Y');
    }

    private function path(array $summary, string $title, string $ext): string
    {
        $dir = 'exports/'.strtolower($summary['type']).'/'.$summary['period'];
        Storage::disk('local')->makeDirectory($dir);

        return Storage::disk('local')->path($dir.'/'.Str::slug($title).'-'.Str::random(6).'.'.$ext);
    }
}
