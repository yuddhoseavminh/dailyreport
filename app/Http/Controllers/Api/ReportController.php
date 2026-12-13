<?php

namespace App\Http\Controllers\Api;

use App\Enums\ProductType;
use App\Enums\ReportStatus;
use App\Http\Controllers\Concerns\ScopesBranches;
use App\Http\Controllers\Controller;
use App\Http\Requests\SaveReportRequest;
use App\Http\Resources\ReportResource;
use App\Models\Report;
use App\Services\ReportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class ReportController extends Controller
{
    use ScopesBranches;

    public function __construct(private ReportService $service) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Report::class);
        $request->validate([
            'status' => ['nullable', 'string'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'per_page' => ['nullable', 'integer', 'min:5', 'max:100'],
            'sort' => ['nullable', Rule::in(['report_date', '-report_date', 'created_at', '-created_at', 'submitted_at', '-submitted_at'])],
        ]);

        $branchIds = $this->scopedBranchIds($request);
        $statuses = array_values(array_intersect(explode(',', (string) $request->input('status')), ReportStatus::values()));
        $purchased = ProductType::Purchased->value;
        $sort = $request->input('sort', '-report_date');

        $reports = Report::query()
            ->with(['branch', 'creator', 'approver'])
            ->withCount('items')
            ->addSelect([
                'purchased_qty' => DB::table('report_items')->selectRaw('COALESCE(SUM(quantity),0)')
                    ->whereColumn('report_id', 'reports.id')->where('product_type', $purchased),
                'free_qty' => DB::table('report_items')->selectRaw('COALESCE(SUM(quantity),0)')
                    ->whereColumn('report_id', 'reports.id')->where('product_type', '!=', $purchased),
            ])
            ->when($branchIds !== null, fn ($q) => $q->whereIn('branch_id', $branchIds))
            ->when($statuses, fn ($q) => $q->whereIn('status', $statuses))
            ->when($request->input('from'), fn ($q, $v) => $q->where('report_date', '>=', $v))
            ->when($request->input('to'), fn ($q, $v) => $q->where('report_date', '<=', $v))
            ->when($request->boolean('mine'), fn ($q) => $q->where('created_by', $request->user()->id))
            // Approvers do not see other people's unsent drafts in the approval queue.
            ->when($request->boolean('review_queue'), fn ($q) => $q->whereIn('status', ReportStatus::pendingValues()))
            ->when($request->input('search'), fn ($q, $v) => $q->where(function ($q) use ($v) {
                $q->where('report_number', 'like', "%{$v}%")
                    ->orWhereHas('items', fn ($q) => $q->where('product_name', 'like', "%{$v}%")->orWhere('product_code', 'like', "%{$v}%"));
            }))
            ->orderBy(ltrim($sort, '-'), str_starts_with($sort, '-') ? 'desc' : 'asc')
            ->orderByDesc('id')
            ->paginate($request->integer('per_page', 20));

        return ReportResource::collection($reports);
    }

    public function store(SaveReportRequest $request): JsonResponse
    {
        Gate::authorize('create', Report::class);
        $data = $request->validated();
        $submit = (bool) ($data['submit'] ?? false);
        if ($submit) {
            abort_unless($request->user()->hasPermission('reports.submit'), 403);
        }

        $report = $this->service->create($request->user(), $data, $submit);

        return $this->show($request, $report)->response()->setStatusCode(201);
    }

    public function show(Request $request, Report $report): ReportResource
    {
        Gate::authorize('view', $report);

        return new ReportResource($report->load([
            'branch', 'creator', 'reviewer', 'approver', 'items.brand', 'approvals.user', 'attachments',
        ]));
    }

    public function update(SaveReportRequest $request, Report $report): ReportResource
    {
        Gate::authorize('update', $report);
        $data = $request->validated();
        $report = $this->service->update($report, $request->user(), $data);

        if (! empty($data['submit'])) {
            Gate::authorize('submit', $report);
            $report = $this->service->submit($report, $request->user());
        }

        return $this->show($request, $report);
    }

    public function destroy(Request $request, Report $report): JsonResponse
    {
        Gate::authorize('delete', $report);
        $this->service->delete($report, $request->user());

        return response()->json(['ok' => true]);
    }

    public function submit(Request $request, Report $report): ReportResource
    {
        Gate::authorize('submit', $report);

        return $this->show($request, $this->service->submit($report, $request->user()));
    }

    public function startReview(Request $request, Report $report): ReportResource
    {
        Gate::authorize('review', $report);

        return $this->show($request, $this->service->startReview($report, $request->user()));
    }

    public function approve(Request $request, Report $report): ReportResource
    {
        Gate::authorize('review', $report);
        $data = $request->validate(['comment' => ['nullable', 'string', 'max:1000']]);

        return $this->show($request, $this->service->approve($report, $request->user(), $data['comment'] ?? null));
    }

    public function reject(Request $request, Report $report): ReportResource
    {
        Gate::authorize('review', $report);
        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:1000']]);

        return $this->show($request, $this->service->reject($report, $request->user(), $data['reason']));
    }

    public function requestCorrection(Request $request, Report $report): ReportResource
    {
        Gate::authorize('reopen', $report);
        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:1000']]);

        return $this->show($request, $this->service->requestCorrection($report, $request->user(), $data['reason']));
    }
}
