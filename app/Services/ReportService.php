<?php

namespace App\Services;

use App\Enums\ApprovalAction;
use App\Enums\ProductType;
use App\Enums\ReportStatus;
use App\Exceptions\ReportWorkflowException;
use App\Models\Branch;
use App\Models\Product;
use App\Models\Report;
use App\Models\ReportApproval;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * All report writes and status transitions go through this class so that
 * validation, versioning and the audit trail are applied consistently.
 */
class ReportService
{
    /**
     * @param  array{report_date: string, branch_id: int, note?: string|null, sales_revenue?: numeric-string|null, revenue_currency?: string, items: list<array<string, mixed>>}  $data
     */
    public function create(User $user, array $data, bool $submit = false): Report
    {
        $this->assertBranchAccess($user, (int) $data['branch_id']);

        $report = DB::transaction(function () use ($user, $data) {
            $branch = Branch::findOrFail($data['branch_id']);

            $report = Report::create([
                'report_number' => 'TMP-'.bin2hex(random_bytes(8)),
                'report_date' => $data['report_date'],
                'branch_id' => $branch->id,
                'created_by' => $user->id,
                'status' => ReportStatus::Draft,
                'version' => 1,
                'note' => $data['note'] ?? null,
                'sales_revenue' => $data['sales_revenue'] ?? null,
                'revenue_currency' => $data['revenue_currency'] ?? 'USD',
            ]);

            // Id-based suffix keeps numbers unique without a race-prone counter.
            $report->update(['report_number' => sprintf(
                '%s-%s-%s-%05d',
                Setting::get('report_number_prefix', 'RPT'),
                $branch->code,
                $report->report_date->format('Ymd'),
                $report->id,
            )]);

            $this->syncItems($report, $data['items']);
            $this->recordTransition($report, $user, ApprovalAction::Created, null, ReportStatus::Draft);
            AuditLogger::log('report.created', $report, null, $this->snapshot($report));

            return $report;
        });

        return $submit ? $this->submit($report, $user) : $report->fresh(['items']);
    }

    /**
     * @param  array{report_date?: string, note?: string|null, sales_revenue?: numeric-string|null, revenue_currency?: string, items: list<array<string, mixed>>}  $data
     */
    public function update(Report $report, User $user, array $data): Report
    {
        return DB::transaction(function () use ($report, $data) {
            $report = Report::lockForUpdate()->findOrFail($report->id);
            if (! $report->status->isEditable()) {
                throw new ReportWorkflowException('Only draft or rejected reports can be edited.');
            }

            $before = $this->snapshot($report);
            $report->fill([
                'report_date' => $data['report_date'] ?? $report->report_date,
                'sales_revenue' => array_key_exists('sales_revenue', $data) ? $data['sales_revenue'] : $report->sales_revenue,
                'revenue_currency' => $data['revenue_currency'] ?? $report->revenue_currency,
                'note' => array_key_exists('note', $data) ? $data['note'] : $report->note,
            ])->save();
            $this->syncItems($report, $data['items']);

            AuditLogger::log('report.updated', $report, $before, $this->snapshot($report->fresh()));

            return $report->fresh(['items']);
        });
    }

    /**
     * Submit a draft or corrected report. When the "require_approval" setting is off,
     * the report is approved immediately and counts in official totals right away.
     */
    public function submit(Report $report, User $user): Report
    {
        $autoApprove = ! self::approvalRequired();

        return $this->transition($report, $user, function (Report $report) use ($autoApprove) {
            return match ($report->status) {
                ReportStatus::Draft => [ApprovalAction::Submitted, $autoApprove ? ReportStatus::Approved : ReportStatus::Submitted],
                ReportStatus::Rejected => [ApprovalAction::Resubmitted, $autoApprove ? ReportStatus::Approved : ReportStatus::Resubmitted],
                default => throw new ReportWorkflowException('Only draft or rejected reports can be submitted.'),
            };
        }, function (Report $report) use ($autoApprove, $user) {
            if ($report->items()->count() === 0) {
                throw new ReportWorkflowException('A report needs at least one product before it can be submitted.');
            }
            $report->submitted_at = now();
            $report->rejection_reason = null;
            if ($autoApprove) {
                $report->approved_by = $user->id;
                $report->approved_at = now();
            }
        }, $autoApprove ? 'Auto-approved (approval not required)' : null, withSnapshot: $autoApprove);
    }

    public static function approvalRequired(): bool
    {
        return Setting::get('require_approval') === '1';
    }

    public function startReview(Report $report, User $user): Report
    {
        return $this->transition($report, $user, function (Report $report) {
            if (! in_array($report->status, [ReportStatus::Submitted, ReportStatus::Resubmitted], true)) {
                throw new ReportWorkflowException('Only submitted reports can be put under review.');
            }

            return [ApprovalAction::ReviewStarted, ReportStatus::UnderReview];
        }, function (Report $report) use ($user) {
            $report->reviewed_by = $user->id;
            $report->reviewed_at = now();
        });
    }

    public function approve(Report $report, User $user, ?string $comment = null): Report
    {
        $report = $this->ensureUnderReview($report, $user);

        return $this->transition($report, $user, function (Report $report) {
            if ($report->status !== ReportStatus::UnderReview) {
                throw new ReportWorkflowException('Only reports under review can be approved.');
            }

            return [ApprovalAction::Approved, ReportStatus::Approved];
        }, function (Report $report) use ($user) {
            $report->approved_by = $user->id;
            $report->approved_at = now();
        }, $comment, withSnapshot: true);
    }

    public function reject(Report $report, User $user, string $reason): Report
    {
        $report = $this->ensureUnderReview($report, $user);

        return $this->transition($report, $user, function (Report $report) {
            if ($report->status !== ReportStatus::UnderReview) {
                throw new ReportWorkflowException('Only reports under review can be rejected.');
            }

            return [ApprovalAction::Rejected, ReportStatus::Rejected];
        }, function (Report $report) use ($reason) {
            $report->rejection_reason = $reason;
        }, $reason);
    }

    /**
     * Reopen an approved report for correction. The approved content is kept as a
     * snapshot, the version is bumped and the report returns to the branch as REJECTED.
     */
    public function requestCorrection(Report $report, User $user, string $reason): Report
    {
        return $this->transition($report, $user, function (Report $report) {
            if ($report->status !== ReportStatus::Approved) {
                throw new ReportWorkflowException('Corrections can only be requested on approved reports.');
            }

            return [ApprovalAction::CorrectionRequested, ReportStatus::Rejected];
        }, function (Report $report) use ($reason) {
            $report->version += 1;
            $report->rejection_reason = $reason;
            $report->approved_by = null;
            $report->approved_at = null;
        }, $reason, withSnapshot: true);
    }

    public function delete(Report $report, User $user): void
    {
        DB::transaction(function () use ($report) {
            $report = Report::lockForUpdate()->findOrFail($report->id);
            if ($report->status !== ReportStatus::Draft) {
                throw new ReportWorkflowException('Only draft reports can be deleted.');
            }
            AuditLogger::log('report.deleted', $report, $this->snapshot($report), null);
            $report->delete();
        });
    }

    /** Snapshot used for approvals history and audit trail. */
    public function snapshot(Report $report): array
    {
        $report->loadMissing('items');

        return [
            'report_number' => $report->report_number,
            'report_date' => $report->report_date?->format('Y-m-d'),
            'branch_id' => $report->branch_id,
            'status' => $report->status->value,
            'version' => $report->version,
            'note' => $report->note,
            'sales_revenue' => $report->sales_revenue,
            'revenue_currency' => $report->revenue_currency,
            'items' => $report->items->map(fn ($item) => [
                'line_no' => $item->line_no,
                'brand_id' => $item->brand_id,
                'product_id' => $item->product_id,
                'product_code' => $item->product_code,
                'product_name' => $item->product_name,
                'product_type' => $item->product_type->value,
                'free_source' => $item->free_source?->value,
                'quantity' => (string) $item->quantity,
                'unit_name' => $item->unit_name,
                'purchase_price' => $item->purchase_price === null ? null : (string) $item->purchase_price,
                'remark' => $item->remark,
            ])->values()->all(),
        ];
    }

    private function ensureUnderReview(Report $report, User $user): Report
    {
        $report->refresh();

        return in_array($report->status, [ReportStatus::Submitted, ReportStatus::Resubmitted], true)
            ? $this->startReview($report, $user)
            : $report;
    }

    /**
     * @param  callable(Report): array{0: ApprovalAction, 1: ReportStatus}  $resolve
     * @param  callable(Report): void|null  $mutate
     */
    private function transition(
        Report $report,
        User $user,
        callable $resolve,
        ?callable $mutate = null,
        ?string $comment = null,
        bool $withSnapshot = false,
    ): Report {
        return DB::transaction(function () use ($report, $user, $resolve, $mutate, $comment, $withSnapshot) {
            $report = Report::lockForUpdate()->findOrFail($report->id);
            [$action, $to] = $resolve($report);
            $from = $report->status;

            $snapshot = $withSnapshot ? $this->snapshot($report) : null;
            if ($mutate) {
                $mutate($report);
            }
            $report->status = $to;
            $report->save();

            $this->recordTransition($report, $user, $action, $from, $to, $comment, $snapshot);
            AuditLogger::log(
                'report.'.strtolower($action->value),
                $report,
                ['status' => $from->value],
                ['status' => $to->value, 'version' => $report->version],
                $comment,
            );

            return $report->fresh(['items']);
        });
    }

    private function recordTransition(
        Report $report,
        User $user,
        ApprovalAction $action,
        ?ReportStatus $from,
        ReportStatus $to,
        ?string $comment = null,
        ?array $snapshot = null,
    ): void {
        ReportApproval::create([
            'report_id' => $report->id,
            'user_id' => $user->id,
            'action' => $action,
            'from_status' => $from?->value,
            'to_status' => $to->value,
            'version' => $report->version,
            'comment' => $comment,
            'snapshot' => $snapshot,
        ]);
    }

    /** @param list<array<string, mixed>> $items */
    private function syncItems(Report $report, array $items): void
    {
        if ($items === []) {
            throw ValidationException::withMessages(['items' => 'Add at least one product.']);
        }

        $products = Product::with('unit')
            ->whereIn('id', array_column($items, 'product_id'))
            ->get()
            ->keyBy('id');
        $allowedBrandIds = $report->branch->brands()->pluck('brands.id')->all();

        $errors = [];
        $rows = [];
        foreach (array_values($items) as $index => $item) {
            $product = $products->get($item['product_id']);
            if (! $product || ! $product->is_active) {
                $errors["items.$index.product_id"] = 'The selected product is not available.';

                continue;
            }
            // The line always takes the product's brand; a brand sent by the client must agree with it.
            if (isset($item['brand_id']) && (int) $item['brand_id'] !== (int) $product->brand_id) {
                $errors["items.$index.brand_id"] = 'The product does not belong to the selected brand.';

                continue;
            }
            // When a branch has brand assignments, only those brands may be reported.
            // Products without a brand are not restricted.
            if ($allowedBrandIds !== [] && $product->brand_id !== null && ! in_array($product->brand_id, $allowedBrandIds, true)) {
                $errors["items.$index.brand_id"] = 'This brand is not assigned to the branch.';

                continue;
            }

            $type = ProductType::from($item['product_type']);
            $rows[] = [
                'line_no' => $index + 1,
                'brand_id' => $product->brand_id,
                'product_id' => $product->id,
                'product_unit_id' => $product->product_unit_id,
                'product_code' => $product->code,
                'product_name' => $product->name,
                'unit_name' => $product->unit->name,
                'product_type' => $type,
                'free_source' => $type === ProductType::Free ? $item['free_source'] : null,
                'quantity' => $item['quantity'],
                'purchase_price' => $type === ProductType::Purchased ? ($item['purchase_price'] ?? null) : null,
                'remark' => $item['remark'] ?? null,
            ];
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $report->items()->delete();
        $report->items()->createMany($rows);
        $report->unsetRelation('items');
    }

    private function assertBranchAccess(User $user, int $branchId): void
    {
        if (! $user->canAccessBranch($branchId)) {
            throw ValidationException::withMessages(['branch_id' => 'You are not assigned to this branch.']);
        }
    }
}
