<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Concerns\ScopesBranches;
use App\Http\Controllers\Controller;
use App\Http\Resources\SalesReportResource;
use App\Models\SalesReport;
use App\Services\AuditLogger;
use App\Services\SalesReportExporter;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SalesReportController extends Controller
{
    use ScopesBranches;

    public function index(Request $request): AnonymousResourceCollection
    {
        return SalesReportResource::collection($this->query($request)->paginate(20));
    }

    public function export(Request $request, SalesReportExporter $exporter): StreamedResponse
    {
        $data = $request->validate([
            'month' => ['nullable', 'date_format:Y-m'],
            'format' => ['nullable', Rule::in(['xlsx', 'pdf'])],
            'branch_id' => ['nullable', 'integer'],
        ]);
        $month = isset($data['month']) ? CarbonImmutable::createFromFormat('!Y-m', $data['month']) : CarbonImmutable::today()->startOfMonth();
        $branchIds = $this->scopedBranchIds($request);

        if (($data['format'] ?? 'xlsx') === 'pdf') {
            return response()->streamDownload(function () use ($exporter, $month, $branchIds) {
                echo $exporter->pdf($month, $branchIds);
            }, 'sales-reports-'.$month->format('Y-m').'.pdf', ['Content-Type' => 'application/pdf']);
        }

        return response()->streamDownload(function () use ($exporter, $month, $branchIds) {
            $exporter->write($month, $branchIds);
        }, 'sales-reports-'.$month->format('Y-m').'.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    private function query(Request $request): Builder
    {
        $data = $request->validate([
            'branch_id' => ['nullable', 'integer'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', Rule::when($request->filled('from'), 'after_or_equal:from')],
        ]);
        $branchIds = $this->scopedBranchIds($request);

        return SalesReport::with(['branch', 'creator'])
            ->when($branchIds !== null, fn ($query) => $query->whereIn('branch_id', $branchIds))
            ->when($data['from'] ?? null, fn ($query, $date) => $query->where('report_date', '>=', $date))
            ->when($data['to'] ?? null, fn ($query, $date) => $query->where('report_date', '<=', $date))
            ->orderByDesc('report_date')->orderByDesc('id');
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request);
        abort_unless($request->user()->canAccessBranch((int) $data['branch_id']), 403);

        $report = DB::transaction(function () use ($request, $data) {
            $report = SalesReport::create($data + ['created_by' => $request->user()->id]);
            AuditLogger::log('sales_report.created', $report, null, $report->toArray());

            return $report;
        });

        return (new SalesReportResource($report->load(['branch', 'creator'])))->response()->setStatusCode(201);
    }

    public function update(Request $request, SalesReport $salesReport): SalesReportResource
    {
        abort_unless($request->user()->canAccessBranch($salesReport->branch_id), 404);
        abort_unless($salesReport->canBeUpdatedBy($request->user()), 403);
        $data = $this->validated($request, $salesReport);

        DB::transaction(function () use ($salesReport, $data) {
            $salesReport->update($data);
            AuditLogger::changes('sales_report.updated', $salesReport);
        });

        return new SalesReportResource($salesReport->load(['branch', 'creator']));
    }

    /** @return array{report_date: string, branch_id?: int, sales_revenue: numeric-string, revenue_currency: string, total_receipts: int, online_receipts: int, note?: string|null} */
    private function validated(Request $request, ?SalesReport $report = null): array
    {
        return $request->validate([
            'branch_id' => $report ? ['prohibited'] : ['required', 'integer', Rule::exists('branches', 'id')->where('is_active', true)->whereNull('deleted_at')],
            'report_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today', Rule::unique('sales_reports')->where('branch_id', $report?->branch_id ?? $request->integer('branch_id'))->ignore($report)],
            'sales_revenue' => ['required', 'numeric', 'min:0', 'max:999999999999.99', 'decimal:0,2'],
            'revenue_currency' => ['required', Rule::in(['USD', 'KHR'])],
            'total_receipts' => ['required', 'integer', 'min:0', 'max:99999999'],
            'online_receipts' => ['required', 'integer', 'min:0', 'max:99999999', 'lte:total_receipts'],
            'note' => ['nullable', 'string', 'max:2000'],
        ]);
    }
}
