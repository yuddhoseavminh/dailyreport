<?php

namespace App\Services;

use App\Enums\FreeSource;
use App\Enums\ProductType;
use App\Enums\ReportStatus;
use App\Models\Branch;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Builds Branch → Brand → Product summaries from real report data.
 *
 * Official quantities come only from APPROVED reports. Pending, rejected,
 * draft and missing reports are reported separately as a per-branch status so
 * that a branch without an approved report is never shown as "zero activity".
 */
class ReportAggregator
{
    public const BRANCH_APPROVED = 'APPROVED';

    public const BRANCH_PARTIAL = 'PARTIAL';

    public const BRANCH_PENDING = 'PENDING';

    public const BRANCH_REJECTED = 'REJECTED';

    public const BRANCH_MISSING = 'MISSING';

    /** Label used for report lines whose product has no brand. */
    public const NO_BRAND = 'No brand';

    /** @param list<int>|null $branchIds null = every branch */
    public function daily(CarbonImmutable $date, ?array $branchIds = null, ?int $brandId = null): array
    {
        return $this->build('DAILY', $date->startOfDay(), $date->startOfDay(), $date->format('Y-m-d'), $branchIds, $brandId);
    }

    /** @param list<int>|null $branchIds null = every branch */
    public function monthly(CarbonImmutable $month, ?array $branchIds = null, ?int $brandId = null): array
    {
        $from = $month->startOfMonth();
        $to = $month->endOfMonth()->startOfDay();

        return $this->build('MONTHLY', $from, $to, $from->format('Y-m'), $branchIds, $brandId);
    }

    /** @param list<int>|null $branchIds */
    public function range(CarbonImmutable $from, CarbonImmutable $to, ?array $branchIds = null, ?int $brandId = null): array
    {
        return $this->build('RANGE', $from, $to, $from->format('Y-m-d').'_'.$to->format('Y-m-d'), $branchIds, $brandId);
    }

    /** @param list<int>|null $branchIds */
    private function build(string $type, CarbonImmutable $from, CarbonImmutable $to, string $period, ?array $branchIds, ?int $brandId): array
    {
        $fromDate = $from->format('Y-m-d');
        $toDate = $to->format('Y-m-d');

        $quantities = $this->approvedQuantities($fromDate, $toDate, $branchIds, $brandId)->groupBy('branch_id');
        $statusCounts = $this->statusCounts($fromDate, $toDate, $branchIds)->keyBy('branch_id');
        $pendingQty = $this->pendingQuantities($fromDate, $toDate, $branchIds, $brandId);
        $reportedDays = $type === 'DAILY' ? collect() : $this->reportedDays($fromDate, $toDate, $branchIds);

        // Active branches are expected to report; inactive ones appear only if they have data.
        $branches = Branch::withTrashed()
            ->when($branchIds !== null, fn ($q) => $q->whereIn('id', $branchIds))
            ->where(function ($q) use ($quantities, $statusCounts) {
                $q->where(fn ($q) => $q->where('is_active', true)->whereNull('deleted_at'))
                    ->orWhereIn('id', $quantities->keys()->merge($statusCounts->keys())->all());
            })
            ->orderBy('name')
            ->get();

        // Days that could have been reported (never future days).
        $today = CarbonImmutable::today();
        $expectedDays = collect(CarbonPeriod::create($from, min($to, $today)))
            ->map(fn ($d) => $d->format('Y-m-d'))
            ->filter(fn ($d) => $d >= $fromDate && $d <= $toDate)
            ->values();

        $branchRows = [];
        foreach ($branches as $branch) {
            $rows = ($quantities->get($branch->id) ?? collect())
                ->map(fn ($r) => $this->formatRow($r))
                ->sortBy([['brand_name', 'asc'], ['product_name', 'asc']])
                ->values();

            $counts = $statusCounts->get($branch->id);
            $countsArr = [
                'approved' => (int) ($counts->approved ?? 0),
                'pending' => (int) ($counts->pending ?? 0),
                'rejected' => (int) ($counts->rejected ?? 0),
                'draft' => (int) ($counts->draft ?? 0),
            ];

            $entry = [
                'branch_id' => $branch->id,
                'branch_code' => $branch->code,
                'branch_name' => $branch->name,
                'branch_name_km' => $branch->name_km,
                'status' => $this->branchStatus($countsArr),
                'report_counts' => $countsArr,
                'pending_quantity' => (float) ($pendingQty[$branch->id] ?? 0),
                'rows' => $rows->all(),
                'totals' => $this->totals($rows),
            ];

            if ($type !== 'DAILY') {
                $days = $reportedDays->get($branch->id, collect())->all();
                $entry['reported_days'] = count($days);
                $entry['expected_days'] = $expectedDays->count();
                $entry['missing_days'] = $expectedDays->diff($days)->values()->all();
            }

            $branchRows[] = $entry;
        }

        $all = collect($branchRows);

        return [
            'type' => $type,
            'period' => $period,
            'from' => $fromDate,
            'to' => $toDate,
            'generated_at' => now()->toIso8601String(),
            'branches' => $branchRows,
            'totals' => $this->totals($all->flatMap(fn ($b) => $b['rows'])),
            'brand_totals' => $this->brandTotals($all->flatMap(fn ($b) => $b['rows'])),
            'status_summary' => [
                'branches' => $all->count(),
                'approved' => $all->where('status', self::BRANCH_APPROVED)->count(),
                'partial' => $all->where('status', self::BRANCH_PARTIAL)->count(),
                'pending' => $all->where('status', self::BRANCH_PENDING)->count(),
                'rejected' => $all->where('status', self::BRANCH_REJECTED)->count(),
                'missing' => $all->where('status', self::BRANCH_MISSING)->count(),
                'missing_branches' => $all->where('status', self::BRANCH_MISSING)->pluck('branch_name')->values()->all(),
            ],
        ];
    }

    /** @param list<int>|null $branchIds */
    private function approvedQuantities(string $from, string $to, ?array $branchIds, ?int $brandId): Collection
    {
        $purchased = ProductType::Purchased->value;
        $free = ProductType::Free->value;
        $fromPurchase = FreeSource::FromPurchase->value;
        $external = FreeSource::External->value;

        return DB::table('report_items as i')
            ->join('reports as r', 'r.id', '=', 'i.report_id')
            // Left join: lines for products without a brand are reported under NO_BRAND.
            ->leftJoin('brands as b', 'b.id', '=', 'i.brand_id')
            ->whereNull('r.deleted_at')
            ->where('r.status', ReportStatus::Approved->value)
            ->whereBetween('r.report_date', [$from, $to])
            ->when($branchIds !== null, fn ($q) => $q->whereIn('r.branch_id', $branchIds))
            ->when($brandId, fn ($q) => $q->where('i.brand_id', $brandId))
            ->groupBy('r.branch_id', 'i.brand_id', 'b.name', 'i.product_id')
            ->select([
                'r.branch_id',
                'i.brand_id',
                DB::raw("COALESCE(b.name, '".self::NO_BRAND."') as brand_name"),
                'i.product_id',
                DB::raw('MAX(i.product_code) as product_code'),
                DB::raw('MAX(i.product_name) as product_name'),
                DB::raw('MAX(i.unit_name) as unit_name'),
                DB::raw("SUM(CASE WHEN i.product_type = '$purchased' THEN i.quantity ELSE 0 END) as purchased"),
                DB::raw("SUM(CASE WHEN i.product_type = '$free' AND i.free_source = '$fromPurchase' THEN i.quantity ELSE 0 END) as free_from_purchase"),
                DB::raw("SUM(CASE WHEN i.product_type = '$free' AND i.free_source = '$external' THEN i.quantity ELSE 0 END) as free_external"),
            ])
            ->get();
    }

    /** @param list<int>|null $branchIds */
    private function statusCounts(string $from, string $to, ?array $branchIds): Collection
    {
        $pending = "'".implode("','", ReportStatus::pendingValues())."'";

        return DB::table('reports')
            ->whereNull('deleted_at')
            ->whereBetween('report_date', [$from, $to])
            ->when($branchIds !== null, fn ($q) => $q->whereIn('branch_id', $branchIds))
            ->groupBy('branch_id')
            ->select([
                'branch_id',
                DB::raw("SUM(CASE WHEN status = 'APPROVED' THEN 1 ELSE 0 END) as approved"),
                DB::raw("SUM(CASE WHEN status IN ($pending) THEN 1 ELSE 0 END) as pending"),
                DB::raw("SUM(CASE WHEN status = 'REJECTED' THEN 1 ELSE 0 END) as rejected"),
                DB::raw("SUM(CASE WHEN status = 'DRAFT' THEN 1 ELSE 0 END) as draft"),
            ])
            ->get();
    }

    /**
     * Quantities in reports that are submitted but not yet approved — shown separately, never in official totals.
     *
     * @param  list<int>|null  $branchIds
     * @return array<int, string>
     */
    private function pendingQuantities(string $from, string $to, ?array $branchIds, ?int $brandId): array
    {
        return DB::table('report_items as i')
            ->join('reports as r', 'r.id', '=', 'i.report_id')
            ->whereNull('r.deleted_at')
            ->whereIn('r.status', ReportStatus::pendingValues())
            ->whereBetween('r.report_date', [$from, $to])
            ->when($branchIds !== null, fn ($q) => $q->whereIn('r.branch_id', $branchIds))
            ->when($brandId, fn ($q) => $q->where('i.brand_id', $brandId))
            ->groupBy('r.branch_id')
            ->select(['r.branch_id', DB::raw('SUM(i.quantity) as qty')])
            ->pluck('qty', 'branch_id')
            ->all();
    }

    /**
     * Distinct dates per branch that have at least one non-draft report.
     *
     * @param  list<int>|null  $branchIds
     */
    private function reportedDays(string $from, string $to, ?array $branchIds): Collection
    {
        return DB::table('reports')
            ->whereNull('deleted_at')
            ->where('status', '!=', ReportStatus::Draft->value)
            ->whereBetween('report_date', [$from, $to])
            ->when($branchIds !== null, fn ($q) => $q->whereIn('branch_id', $branchIds))
            ->distinct()
            ->get(['branch_id', 'report_date'])
            ->groupBy('branch_id')
            ->map(fn ($rows) => $rows->map(fn ($r) => substr((string) $r->report_date, 0, 10))->unique()->values());
    }

    /** @param array{approved: int, pending: int, rejected: int, draft: int} $c */
    private function branchStatus(array $c): string
    {
        if ($c['approved'] > 0) {
            return ($c['pending'] + $c['rejected']) > 0 ? self::BRANCH_PARTIAL : self::BRANCH_APPROVED;
        }
        if ($c['pending'] > 0) {
            return self::BRANCH_PENDING;
        }
        if ($c['rejected'] > 0) {
            return self::BRANCH_REJECTED;
        }

        return self::BRANCH_MISSING;
    }

    private function formatRow(object $r): array
    {
        $purchased = (float) $r->purchased;
        $fromPurchase = (float) $r->free_from_purchase;
        $external = (float) $r->free_external;

        return [
            'brand_id' => $r->brand_id === null ? null : (int) $r->brand_id,
            'brand_name' => $r->brand_name,
            'product_id' => (int) $r->product_id,
            'product_code' => $r->product_code,
            'product_name' => $r->product_name,
            'unit_name' => $r->unit_name,
            'purchased' => $purchased,
            'free_from_purchase' => $fromPurchase,
            'free_external' => $external,
            'total_free' => $fromPurchase + $external,
            'total' => $purchased + $fromPurchase + $external,
        ];
    }

    private function totals(Collection $rows): array
    {
        return [
            'purchased' => (float) $rows->sum('purchased'),
            'free_from_purchase' => (float) $rows->sum('free_from_purchase'),
            'free_external' => (float) $rows->sum('free_external'),
            'total_free' => (float) $rows->sum('total_free'),
            'total' => (float) $rows->sum('total'),
        ];
    }

    private function brandTotals(Collection $rows): array
    {
        return $rows->groupBy('brand_id')
            ->map(fn ($g) => ['brand_id' => $g->first()['brand_id'], 'brand_name' => $g->first()['brand_name']] + $this->totals($g))
            ->sortByDesc('total')
            ->values()
            ->all();
    }
}
