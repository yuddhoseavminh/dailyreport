<?php

namespace App\Http\Controllers\Api;

use App\Enums\FreeSource;
use App\Enums\ProductType;
use App\Enums\ReportStatus;
use App\Http\Controllers\Concerns\ScopesBranches;
use App\Http\Controllers\Controller;
use App\Models\ReportItem;
use App\Support\Permissions;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Line-level listing behind the Purchased Products and Free Products report pages. */
class ReportItemController extends Controller
{
    use ScopesBranches;

    public function index(Request $request): JsonResponse
    {
        abort_unless($request->user()->hasPermission(Permissions::REPORTS_VIEW), 403);
        $query = $this->query($request);

        // select() replaces `report_items.*` so only aggregates are returned (MySQL ONLY_FULL_GROUP_BY).
        $totals = (clone $query)->toBase()->reorder()
            ->select(DB::raw('COALESCE(SUM(report_items.quantity),0) as quantity'), DB::raw('COUNT(*) as line_count'))
            ->selectRaw("COALESCE(SUM(CASE WHEN report_items.free_source = 'FROM_PURCHASE' THEN report_items.quantity ELSE 0 END),0) as from_purchase")
            ->selectRaw("COALESCE(SUM(CASE WHEN report_items.free_source = 'EXTERNAL' THEN report_items.quantity ELSE 0 END),0) as external")
            ->selectRaw('COALESCE(SUM(report_items.quantity * report_items.purchase_price),0) as amount')
            ->first();

        $page = $query->paginate($request->integer('per_page', 25));

        return response()->json([
            'data' => collect($page->items())->map(fn (ReportItem $i) => $this->row($i)),
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
            ],
            'totals' => [
                'quantity' => (float) $totals->quantity,
                'lines' => (int) $totals->line_count,
                'free_from_purchase' => (float) $totals->from_purchase,
                'free_external' => (float) $totals->external,
                'amount' => (float) $totals->amount,
            ],
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        abort_unless($request->user()->hasPermission(Permissions::REPORTS_EXPORT), 403);
        $query = $this->query($request);
        $name = Str::lower($request->input('product_type', 'all')).'-products-'.now()->format('Ymd-His').'.xlsx';

        return response()->streamDownload(function () use ($query) {
            $writer = new Writer;
            $writer->openToFile('php://output');
            $writer->addRow(Row::fromValuesWithStyle([
                'Report No.', 'Date', 'Branch', 'Status', 'Brand', 'Code', 'Product', 'Type', 'Free Source',
                'Quantity', 'Unit', 'Purchase Price', 'Remark',
            ], new Style(fontBold: true)));
            $query->chunk(1000, function ($items) use ($writer) {
                foreach ($items as $i) {
                    $r = $this->row($i);
                    $writer->addRow(Row::fromValues([
                        $r['report_number'], $r['report_date'], $r['branch_name'], $r['report_status'], $r['brand_name'],
                        $r['product_code'], $r['product_name'], $r['product_type'], $r['free_source'] ?? '',
                        $r['quantity'], $r['unit_name'], $r['purchase_price'] ?? '', $r['remark'] ?? '',
                    ]));
                }
            });
            $writer->close();
        }, $name, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    private function query(Request $request): Builder
    {
        $request->validate([
            'product_type' => ['nullable', Rule::enum(ProductType::class)],
            'free_source' => ['nullable', Rule::enum(FreeSource::class)],
            'status' => ['nullable', 'string'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'brand_id' => ['nullable', 'integer'],
            'product_id' => ['nullable', 'integer'],
            'per_page' => ['nullable', 'integer', 'min:5', 'max:200'],
        ]);
        $branchIds = $this->scopedBranchIds($request);
        $statuses = array_values(array_intersect(explode(',', (string) $request->input('status')), ReportStatus::values()));

        return ReportItem::query()
            ->select('report_items.*')
            ->join('reports', 'reports.id', '=', 'report_items.report_id')
            ->whereNull('reports.deleted_at')
            ->with(['report.branch', 'brand'])
            ->when($branchIds !== null, fn ($q) => $q->whereIn('reports.branch_id', $branchIds))
            ->when($statuses, fn ($q) => $q->whereIn('reports.status', $statuses))
            ->when(! $statuses, fn ($q) => $q->where('reports.status', '!=', ReportStatus::Draft->value))
            ->when($request->input('product_type'), fn ($q, $v) => $q->where('report_items.product_type', $v))
            ->when($request->input('free_source'), fn ($q, $v) => $q->where('report_items.free_source', $v))
            ->when($request->input('brand_id'), fn ($q, $v) => $q->where('report_items.brand_id', $v))
            ->when($request->input('product_id'), fn ($q, $v) => $q->where('report_items.product_id', $v))
            ->when($request->input('from'), fn ($q, $v) => $q->where('reports.report_date', '>=', $v))
            ->when($request->input('to'), fn ($q, $v) => $q->where('reports.report_date', '<=', $v))
            ->when($request->input('search'), fn ($q, $v) => $q->where(fn ($q) => $q
                ->where('report_items.product_name', 'like', "%{$v}%")
                ->orWhere('report_items.product_code', 'like', "%{$v}%")
                ->orWhere('reports.report_number', 'like', "%{$v}%")))
            ->orderByDesc('reports.report_date')
            ->orderBy('report_items.report_id')
            ->orderBy('report_items.line_no');
    }

    private function row(ReportItem $i): array
    {
        return [
            'id' => $i->id,
            'report_id' => $i->report_id,
            'report_number' => $i->report->report_number,
            'report_date' => $i->report->report_date->format('Y-m-d'),
            'report_status' => $i->report->status->value,
            'branch_name' => $i->report->branch->name,
            'brand_name' => $i->brand?->name,
            'product_code' => $i->product_code,
            'product_name' => $i->product_name,
            'product_type' => $i->product_type->value,
            'free_source' => $i->free_source?->value,
            'quantity' => (float) $i->quantity,
            'unit_name' => $i->unit_name,
            'purchase_price' => $i->purchase_price === null ? null : (float) $i->purchase_price,
            'remark' => $i->remark,
        ];
    }
}
