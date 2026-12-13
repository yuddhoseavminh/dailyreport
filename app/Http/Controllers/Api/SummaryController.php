<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Concerns\ScopesBranches;
use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Services\AuditLogger;
use App\Services\ReportAggregator;
use App\Services\ReportExporter;
use App\Support\Permissions;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Daily and monthly Branch → Brand → Product summaries, plus their Excel / PDF exports. */
class SummaryController extends Controller
{
    use ScopesBranches;

    public function __construct(private ReportAggregator $aggregator, private ReportExporter $exporter) {}

    public function daily(Request $request): JsonResponse
    {
        abort_unless($request->user()->hasPermission(Permissions::REPORTS_VIEW), 403);

        return response()->json($this->dailySummary($request));
    }

    public function monthly(Request $request): JsonResponse
    {
        abort_unless($request->user()->hasPermission(Permissions::REPORTS_VIEW), 403);

        return response()->json($this->monthlySummary($request));
    }

    public function export(Request $request, string $type): BinaryFileResponse
    {
        abort_unless($request->user()->hasPermission(Permissions::REPORTS_EXPORT), 403);
        abort_unless(in_array($type, ['daily', 'monthly'], true), 404);
        $format = $request->validate(['format' => ['required', 'in:xlsx,pdf']])['format'];

        $summary = $type === 'daily' ? $this->dailySummary($request) : $this->monthlySummary($request);
        $branchName = $request->filled('branch_id') ? Branch::withTrashed()->find($request->integer('branch_id'))?->name : null;
        $title = $this->exporter->title($summary, $branchName);
        $path = $format === 'xlsx' ? $this->exporter->excel($summary, $title) : $this->exporter->pdf($summary, $title);

        AuditLogger::log('report.exported', null, null, [
            'type' => $type, 'format' => $format, 'period' => $summary['period'], 'branch_id' => $request->input('branch_id'),
        ], $title);

        return response()->download($path, Str::slug($title).'.'.$format)->deleteFileAfterSend();
    }

    private function dailySummary(Request $request): array
    {
        $request->validate(['date' => ['nullable', 'date_format:Y-m-d'], 'brand_id' => ['nullable', 'integer']]);
        $date = CarbonImmutable::parse($request->input('date', today()->format('Y-m-d')));

        return $this->aggregator->daily($date, $this->scopedBranchIds($request), $request->integer('brand_id') ?: null);
    }

    private function monthlySummary(Request $request): array
    {
        $request->validate(['month' => ['nullable', 'date_format:Y-m'], 'brand_id' => ['nullable', 'integer']]);
        $month = CarbonImmutable::parse($request->input('month', today()->format('Y-m')).'-01');

        return $this->aggregator->monthly($month, $this->scopedBranchIds($request), $request->integer('brand_id') ?: null);
    }
}
