<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['report_date', 'branch_id', 'created_by', 'sales_revenue', 'revenue_currency', 'total_receipts', 'online_receipts', 'note'])]
class SalesReport extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'report_date' => 'date:Y-m-d',
            'sales_revenue' => 'decimal:2',
            'total_receipts' => 'integer',
            'online_receipts' => 'integer',
        ];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class)->withTrashed();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    public function canBeUpdatedBy(User $user): bool
    {
        return $user->hasPermission('reports.create')
            && $user->canAccessBranch($this->branch_id)
            && ($this->created_by === $user->id || $user->hasPermission('reports.update_any'));
    }
}
