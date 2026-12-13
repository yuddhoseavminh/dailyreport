<?php

namespace App\Services\Telegram;

use App\Models\ProductUnit;
use App\Models\Setting;
use App\Services\ReportAggregator;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Formats aggregated summaries as Khmer Telegram HTML messages:
 * date, branch status, then separate Purchased and Free product lists grouped by brand.
 */
class TelegramMessageBuilder
{
    private const STATUS = [
        ReportAggregator::BRANCH_APPROVED => '✅ បានអនុម័ត',
        ReportAggregator::BRANCH_PARTIAL => '🟠 អនុម័តមួយផ្នែក',
        ReportAggregator::BRANCH_PENDING => '⏳ កំពុងរង់ចាំអនុម័ត',
        ReportAggregator::BRANCH_REJECTED => '❌ បានបដិសេធ',
        ReportAggregator::BRANCH_MISSING => '⚠️ មិនទាន់រាយការណ៍',
    ];

    private const WEEKDAYS = ['អាទិត្យ', 'ច័ន្ទ', 'អង្គារ', 'ពុធ', 'ព្រហស្បតិ៍', 'សុក្រ', 'សៅរ៍'];

    private const MONTHS = ['មករា', 'កុម្ភៈ', 'មីនា', 'មេសា', 'ឧសភា', 'មិថុនា', 'កក្កដា', 'សីហា', 'កញ្ញា', 'តុលា', 'វិច្ឆិកា', 'ធ្នូ'];

    /** @var array<string, string>|null English unit name => Khmer unit name */
    private ?array $units = null;

    /** Management group: every branch's status, then all branches' products combined. */
    public function dailyConsolidated(array $summary): string
    {
        $s = $summary['status_summary'];
        $lines = [
            '📊 <b>របាយការណ៍សរុបប្រចាំថ្ងៃ — គ្រប់សាខា</b>',
            '🏢 '.e(Setting::get('company_name')),
            '📅 '.$this->date($summary),
            '',
            sprintf('<b>ស្ថានភាពសាខា</b> (%d សាខា)', $s['branches']),
        ];

        foreach ($summary['branches'] as $branch) {
            $lines[] = sprintf('• %s — %s · សរុប <b>%s</b>', e($this->branchName($branch)), self::STATUS[$branch['status']] ?? $branch['status'], $this->n($branch['totals']['total']));
        }

        $rows = collect($summary['branches'])->flatMap(fn ($b) => $b['rows']);
        $lines = array_merge($lines, [''], $this->productSections($this->mergeByProduct($rows)), [''], $this->totalLines($summary['totals']));

        if ($s['missing_branches'] !== []) {
            $names = collect($summary['branches'])->where('status', ReportAggregator::BRANCH_MISSING)->map(fn ($b) => $this->branchName($b));
            $lines[] = '';
            $lines[] = '⚠️ <b>សាខាមិនទាន់រាយការណ៍៖</b> '.e($names->implode(', '));
        }

        $lines[] = '';
        $lines[] = '<i>បរិមាណរាប់តែរបាយការណ៍ដែលបានអនុម័ត។ ព័ត៌មានលម្អិតមាននៅក្នុងឯកសារ Excel / PDF ភ្ជាប់។</i>';

        return implode("\n", $lines);
    }

    /** Branch group (daily or monthly): only this branch's data. */
    public function branch(array $summary): string
    {
        $monthly = $summary['type'] !== 'DAILY';
        $branch = $summary['branches'][0] ?? null;

        $lines = [
            $monthly ? '📊 <b>របាយការណ៍ប្រចាំខែ</b>' : '📊 <b>របាយការណ៍ប្រចាំថ្ងៃ</b>',
            '🏢 សាខា៖ <b>'.e($branch ? $this->branchName($branch) : '-').'</b>',
            '📅 '.$this->date($summary),
        ];

        if ($branch === null) {
            $lines[] = 'មិនមានទិន្នន័យ។';

            return implode("\n", $lines);
        }

        $lines[] = 'ស្ថានភាព៖ '.(self::STATUS[$branch['status']] ?? $branch['status']).$this->countsText($branch['report_counts']);
        if ($monthly) {
            $lines[] = sprintf('ថ្ងៃបានរាយការណ៍៖ %d / %d', $branch['reported_days'], $branch['expected_days']);
            if ($branch['missing_days'] !== []) {
                $lines[] = '⚠️ ថ្ងៃមិនទាន់រាយការណ៍៖ '.implode(', ', array_map(fn ($d) => (int) substr($d, 8, 2), $branch['missing_days']));
            }
        }
        $lines[] = '';

        if ($branch['rows'] === []) {
            $lines[] = '<i>មិនមានទិន្នន័យផលិតផលដែលបានអនុម័តសម្រាប់រយៈពេលនេះទេ។</i>';
        } else {
            $lines = array_merge($lines, $this->productSections(collect($branch['rows'])), [''], $this->totalLines($branch['totals']));
        }

        if ($branch['pending_quantity'] > 0) {
            $lines[] = '⏳ បរិមាណកំពុងរង់ចាំអនុម័ត (មិនទាន់រាប់)៖ '.$this->n($branch['pending_quantity']);
        }

        $lines[] = '';
        $lines[] = '<i>បរិមាណរាប់តែរបាយការណ៍ដែលបានអនុម័ត។</i>';

        return implode("\n", $lines);
    }

    /** "🛒 Purchased" and "🎁 Free" lists, each grouped by brand. @return list<string> */
    private function productSections(Collection $rows): array
    {
        $lines = [];

        $purchased = $rows->filter(fn ($r) => $r['purchased'] > 0);
        $lines[] = '🛒 <b>ផលិតផលទិញ</b>';
        if ($purchased->isEmpty()) {
            $lines[] = '  —';
        }
        foreach ($this->byBrand($purchased) as $brand => $items) {
            $lines[] = '🏷 '.e($brand);
            foreach ($items as $r) {
                $lines[] = sprintf('   • %s — <b>%s</b> %s', e($r['product_name']), $this->n($r['purchased']), e($this->unit($r['unit_name'])));
            }
        }

        $free = $rows->filter(fn ($r) => $r['total_free'] > 0);
        $lines[] = '';
        $lines[] = '🎁 <b>ផលិតផលឥតគិតថ្លៃ</b>';
        if ($free->isEmpty()) {
            $lines[] = '  —';
        }
        foreach ($this->byBrand($free) as $brand => $items) {
            $lines[] = '🏷 '.e($brand);
            foreach ($items as $r) {
                $sources = array_filter([
                    $r['free_from_purchase'] > 0 ? 'ថែមពីការទិញ '.$this->n($r['free_from_purchase']) : null,
                    $r['free_external'] > 0 ? 'ខាងក្រៅ '.$this->n($r['free_external']) : null,
                ]);
                $lines[] = sprintf('   • %s — <b>%s</b> %s (%s)', e($r['product_name']), $this->n($r['total_free']), e($this->unit($r['unit_name'])), implode(' · ', $sources));
            }
        }

        return $lines;
    }

    /** @return list<string> */
    private function totalLines(array $t): array
    {
        return [
            '📦 <b>សរុប</b>',
            '   ទិញ៖ <b>'.$this->n($t['purchased']).'</b>',
            sprintf('   ឥតគិតថ្លៃ៖ <b>%s</b> (ថែមពីការទិញ %s · ខាងក្រៅ %s)', $this->n($t['total_free']), $this->n($t['free_from_purchase']), $this->n($t['free_external'])),
            '   សរុបទាំងអស់៖ <b>'.$this->n($t['total']).'</b>',
        ];
    }

    /** Combine the same product across branches (management message). */
    private function mergeByProduct(Collection $rows): Collection
    {
        return $rows->groupBy('product_id')->map(function (Collection $group) {
            $first = $group->first();
            foreach (['purchased', 'free_from_purchase', 'free_external', 'total_free', 'total'] as $k) {
                $first[$k] = $group->sum($k);
            }

            return $first;
        })->values();
    }

    private function byBrand(Collection $rows): Collection
    {
        return $rows
            ->sortBy([['brand_name', 'asc'], ['product_name', 'asc']])
            ->groupBy(fn ($r) => $r['brand_name'] === ReportAggregator::NO_BRAND ? 'គ្មានម៉ាក' : $r['brand_name']);
    }

    /** Khmer date: "ថ្ងៃសៅរ៍ ទី12 ខែធ្នូ ឆ្នាំ2026", or "ខែធ្នូ ឆ្នាំ2026" for monthly reports. */
    private function date(array $summary): string
    {
        $d = CarbonImmutable::parse($summary['from']);
        $month = 'ខែ'.self::MONTHS[$d->month - 1].' ឆ្នាំ'.$d->year;

        return $summary['type'] === 'DAILY'
            ? sprintf('ថ្ងៃ%s ទី%d %s', self::WEEKDAYS[$d->dayOfWeek], $d->day, $month)
            : $month;
    }

    private function countsText(array $c): string
    {
        $parts = array_filter([
            $c['approved'] ? $c['approved'].' អនុម័ត' : null,
            $c['pending'] ? $c['pending'].' រង់ចាំ' : null,
            $c['rejected'] ? $c['rejected'].' បដិសេធ' : null,
            $c['draft'] ? $c['draft'].' ព្រាង' : null,
        ]);

        return $parts ? ' ('.implode(' · ', $parts).')' : '';
    }

    private function branchName(array $branch): string
    {
        return $branch['branch_name_km'] ?: $branch['branch_name'];
    }

    /** Khmer unit name when one is set on the unit, otherwise the original name. */
    private function unit(?string $name): string
    {
        $this->units ??= ProductUnit::query()->whereNotNull('name_km')->pluck('name_km', 'name')->all();

        return $this->units[$name] ?? (string) $name;
    }

    private function n(float|int $value): string
    {
        return rtrim(rtrim(number_format((float) $value, 2), '0'), '.');
    }
}
