<?php

namespace App\Http\Controllers\Api;

use App\Enums\ProductType;
use App\Enums\ReportStatus;
use App\Http\Controllers\Concerns\ScopesBranches;
use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Services\ReportAggregator;
use App\Support\Permissions;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    use ScopesBranches;

    public function __invoke(Request $request, ReportAggregator $aggregator): JsonResponse
    {
        abort_unless($request->user()->hasPermission(Permissions::DASHBOARD_VIEW), 403);
        $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'brand_id' => ['nullable', 'integer'],
        ]);

        $to = CarbonImmutable::parse($request->input('to', today()->format('Y-m-d')));
        $from = CarbonImmutable::parse($request->input('from', $to->startOfMonth()->format('Y-m-d')));
        if ($from->diffInDays($to) > 366) {
            $from = $to->subDays(366);
        }
        $branchIds = $this->scopedBranchIds($request);
        $brandId = $request->integer('brand_id') ?: null;

        $summary = $aggregator->range($from, $to, $branchIds, $brandId);
        $statusCounts = $this->reports($from, $to, $branchIds)
            ->select('status', DB::raw('COUNT(*) as total'))
            ->groupBy('status')
            ->pluck('total', 'status');

        $pending = collect(ReportStatus::pendingValues())->sum(fn ($s) => (int) ($statusCounts[$s] ?? 0));
        $nonDraft = $statusCounts->except(ReportStatus::Draft->value)->sum();

        return response()->json([
            'filters' => ['from' => $from->format('Y-m-d'), 'to' => $to->format('Y-m-d')],
            'kpis' => [
                'total_branches' => Branch::query()->where('is_active', true)
                    ->when($branchIds !== null, fn ($q) => $q->whereIn('id', $branchIds))->count(),
                'total_reports' => (int) $nonDraft,
                'purchased_qty' => $summary['totals']['purchased'],
                'free_qty' => $summary['totals']['total_free'],
                'free_from_purchase_qty' => $summary['totals']['free_from_purchase'],
                'free_external_qty' => $summary['totals']['free_external'],
                'pending_reports' => $pending,
                'approved_reports' => (int) ($statusCounts[ReportStatus::Approved->value] ?? 0),
                'rejected_reports' => (int) ($statusCounts[ReportStatus::Rejected->value] ?? 0),
                'draft_reports' => (int) ($statusCounts[ReportStatus::Draft->value] ?? 0),
                // Branch-days in the period (up to today) without any submitted report.
                'missing_reports' => collect($summary['branches'])->sum(fn ($b) => count($b['missing_days'])),
                'missing_today' => $to->isToday()
                    ? collect($aggregator->daily($to, $branchIds)['status_summary']['missing_branches'])->count()
                    : null,
            ],
            'charts' => [
                'daily_trend' => $this->dailyTrend($from, $to, $branchIds, $brandId),
                'monthly_purchased_vs_free' => $this->monthly($to, $branchIds, $brandId),
                'branch_comparison' => collect($summary['branches'])->map(fn ($b) => [
                    'branch' => $b['branch_name'],
                    'purchased' => $b['totals']['purchased'],
                    'free' => $b['totals']['total_free'],
                    'missing_days' => count($b['missing_days']),
                ])->values(),
                'brand_distribution' => collect($summary['brand_totals'])->take(10)->map(fn ($b) => [
                    'brand' => $b['brand_name'], 'total' => $b['total'], 'purchased' => $b['purchased'], 'free' => $b['total_free'],
                ])->values(),
                'product_stats' => collect($summary['branches'])->flatMap(fn ($b) => $b['rows'])
                    ->groupBy('product_id')
                    ->map(fn ($rows) => [
                        'product' => $rows->first()['product_name'],
                        'brand' => $rows->first()['brand_name'],
                        'purchased' => $rows->sum('purchased'),
                        'free' => $rows->sum('total_free'),
                        'total' => $rows->sum('total'),
                    ])
                    ->sortByDesc('total')->take(10)->values(),
            ],
        ]);
    }

    /** @param list<int>|null $branchIds */
    private function reports(CarbonImmutable $from, CarbonImmutable $to, ?array $branchIds): Builder
    {
        return DB::table('reports')
            ->whereNull('deleted_at')
            ->whereBetween('report_date', [$from->format('Y-m-d'), $to->format('Y-m-d')])
            ->when($branchIds !== null, fn ($q) => $q->whereIn('branch_id', $branchIds));
    }

    /** @param list<int>|null $branchIds */
    private function approvedItems(?array $branchIds, ?int $brandId): Builder
    {
        return DB::table('report_items as i')
            ->join('reports as r', 'r.id', '=', 'i.report_id')
            ->whereNull('r.deleted_at')
            ->where('r.status', ReportStatus::Approved->value)
            ->when($branchIds !== null, fn ($q) => $q->whereIn('r.branch_id', $branchIds))
            ->when($brandId, fn ($q) => $q->where('i.brand_id', $brandId));
    }

    /** @param list<int>|null $branchIds */
    private function dailyTrend(CarbonImmutable $from, CarbonImmutable $to, ?array $branchIds, ?int $brandId): array
    {
        $purchased = ProductType::Purchased->value;
        $qty = $this->approvedItems($branchIds, $brandId)
            ->whereBetween('r.report_date', [$from->format('Y-m-d'), $to->format('Y-m-d')])
            ->groupBy('r.report_date')
            ->select([
                'r.report_date as day',
                DB::raw("SUM(CASE WHEN i.product_type = '$purchased' THEN i.quantity ELSE 0 END) as purchased"),
                DB::raw("SUM(CASE WHEN i.product_type <> '$purchased' THEN i.quantity ELSE 0 END) as free"),
            ])
            ->get()
            ->keyBy(fn ($r) => substr((string) $r->day, 0, 10));

        $counts = $this->reports($from, $to, $branchIds)
            ->where('status', '!=', ReportStatus::Draft->value)
            ->groupBy('report_date')
            ->select('report_date', DB::raw('COUNT(*) as total'))
            ->get()
            ->keyBy(fn ($r) => substr((string) $r->report_date, 0, 10));

        $out = [];
        for ($d = $from; $d->lte($to); $d = $d->addDay()) {
            $key = $d->format('Y-m-d');
            $out[] = [
                'date' => $key,
                'purchased' => (float) ($qty[$key]->purchased ?? 0),
                'free' => (float) ($qty[$key]->free ?? 0),
                'reports' => (int) ($counts[$key]->total ?? 0),
            ];
        }

        return $out;
    }

    /** Last 6 months ending at $to. @param list<int>|null $branchIds */
    private function monthly(CarbonImmutable $to, ?array $branchIds, ?int $brandId): array
    {
        $start = $to->startOfMonth()->subMonths(5);
        $purchased = ProductType::Purchased->value;
        $rows = $this->approvedItems($branchIds, $brandId)
            ->whereBetween('r.report_date', [$start->format('Y-m-d'), $to->endOfMonth()->format('Y-m-d')])
            ->groupBy(DB::raw('SUBSTR(CAST(r.report_date AS CHAR(10)), 1, 7)'))
            ->select([
                DB::raw('SUBSTR(CAST(r.report_date AS CHAR(10)), 1, 7) as month'),
                DB::raw("SUM(CASE WHEN i.product_type = '$purchased' THEN i.quantity ELSE 0 END) as purchased"),
                DB::raw("SUM(CASE WHEN i.product_type <> '$purchased' AND i.free_source = 'FROM_PURCHASE' THEN i.quantity ELSE 0 END) as free_from_purchase"),
                DB::raw("SUM(CASE WHEN i.product_type <> '$purchased' AND i.free_source = 'EXTERNAL' THEN i.quantity ELSE 0 END) as free_external"),
            ])
            ->get()
            ->keyBy('month');

        $out = [];
        for ($m = $start; $m->lte($to); $m = $m->addMonth()) {
            $key = $m->format('Y-m');
            $out[] = [
                'month' => $key,
                'purchased' => (float) ($rows[$key]->purchased ?? 0),
                'free_from_purchase' => (float) ($rows[$key]->free_from_purchase ?? 0),
                'free_external' => (float) ($rows[$key]->free_external ?? 0),
            ];
        }

        return $out;
    }
}
