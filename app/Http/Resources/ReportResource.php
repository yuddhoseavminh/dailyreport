<?php

namespace App\Http\Resources;

use App\Models\Report;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Report */
class ReportResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $user = $request->user();

        return [
            'id' => $this->id,
            'report_number' => $this->report_number,
            'report_date' => $this->report_date->format('Y-m-d'),
            'status' => $this->status->value,
            'version' => $this->version,
            'note' => $this->note,
            'sales_revenue' => $this->sales_revenue,
            'revenue_currency' => $this->revenue_currency,
            'rejection_reason' => $this->rejection_reason,
            'branch' => $this->whenLoaded('branch', fn () => $this->branch->only(['id', 'code', 'name', 'name_km'])),
            'creator' => $this->whenLoaded('creator', fn () => $this->creator->only(['id', 'name'])),
            'reviewer' => $this->whenLoaded('reviewer', fn () => $this->reviewer?->only(['id', 'name'])),
            'approver' => $this->whenLoaded('approver', fn () => $this->approver?->only(['id', 'name'])),
            'submitted_at' => $this->submitted_at?->toIso8601String(),
            'reviewed_at' => $this->reviewed_at?->toIso8601String(),
            'approved_at' => $this->approved_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
            'items_count' => $this->whenCounted('items'),
            'purchased_qty' => $this->when(isset($this->purchased_qty), fn () => (float) $this->purchased_qty),
            'free_qty' => $this->when(isset($this->free_qty), fn () => (float) $this->free_qty),
            'items' => $this->whenLoaded('items', fn () => $this->items->map(fn ($i) => [
                'id' => $i->id,
                'line_no' => $i->line_no,
                'brand_id' => $i->brand_id,
                'brand_name' => $i->relationLoaded('brand') ? $i->brand?->name : null,
                'product_id' => $i->product_id,
                'product_code' => $i->product_code,
                'product_name' => $i->product_name,
                'unit_name' => $i->unit_name,
                'product_type' => $i->product_type->value,
                'free_source' => $i->free_source?->value,
                'quantity' => (float) $i->quantity,
                'purchase_price' => $i->purchase_price === null ? null : (float) $i->purchase_price,
                'remark' => $i->remark,
            ])),
            'approvals' => $this->whenLoaded('approvals', fn () => $this->approvals->map(fn ($a) => [
                'id' => $a->id,
                'action' => $a->action->value,
                'from_status' => $a->from_status,
                'to_status' => $a->to_status,
                'version' => $a->version,
                'comment' => $a->comment,
                'user' => $a->user?->only(['id', 'name']),
                'has_snapshot' => $a->snapshot !== null,
                'snapshot' => $a->snapshot,
                'created_at' => $a->created_at?->toIso8601String(),
            ])),
            'attachments' => $this->whenLoaded('attachments', fn () => $this->attachments->map(fn ($a) => [
                'id' => $a->id,
                'original_name' => $a->original_name,
                'mime_type' => $a->mime_type,
                'size' => $a->size,
                'created_at' => $a->created_at?->toIso8601String(),
            ])),
            'can' => $user ? [
                'update' => $user->can('update', $this->resource),
                'submit' => $user->can('submit', $this->resource) && $this->status->isEditable(),
                'delete' => $user->can('delete', $this->resource),
                'review' => $user->can('review', $this->resource) && $this->status->isPending(),
                'reopen' => $user->can('reopen', $this->resource) && $this->status->value === 'APPROVED',
            ] : null,
        ];
    }
}
