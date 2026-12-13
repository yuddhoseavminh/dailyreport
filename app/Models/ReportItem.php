<?php

namespace App\Models;

use App\Enums\FreeSource;
use App\Enums\ProductType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'report_id', 'line_no', 'brand_id', 'product_id', 'product_unit_id', 'product_code', 'product_name',
    'unit_name', 'product_type', 'free_source', 'quantity', 'purchase_price', 'remark',
])]
class ReportItem extends Model
{
    protected function casts(): array
    {
        return [
            'product_type' => ProductType::class,
            'free_source' => FreeSource::class,
            'quantity' => 'decimal:2',
            'purchase_price' => 'decimal:2',
            'line_no' => 'integer',
        ];
    }

    public function report(): BelongsTo
    {
        return $this->belongsTo(Report::class);
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class)->withTrashed();
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }
}
