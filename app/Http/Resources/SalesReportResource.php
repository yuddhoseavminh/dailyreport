<?php

namespace App\Http\Resources;

use App\Models\SalesReport;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin SalesReport */
class SalesReportResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'report_date' => $this->report_date->format('Y-m-d'),
            'branch' => $this->whenLoaded('branch', fn () => $this->branch->only(['id', 'code', 'name', 'name_km'])),
            'creator' => $this->whenLoaded('creator', fn () => $this->creator->only(['id', 'name'])),
            'sales_revenue' => $this->sales_revenue,
            'revenue_currency' => $this->revenue_currency,
            'total_receipts' => $this->total_receipts,
            'online_receipts' => $this->online_receipts,
            'in_store_receipts' => $this->total_receipts - $this->online_receipts,
            'note' => $this->note,
            'can_update' => $this->resource->canBeUpdatedBy($request->user()),
        ];
    }
}
