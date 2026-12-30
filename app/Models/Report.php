<?php

namespace App\Models;

use App\Enums\ReportStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'report_number', 'report_date', 'branch_id', 'created_by', 'status', 'version', 'note',
    'sales_revenue', 'revenue_currency',
    'submitted_at', 'reviewed_by', 'reviewed_at', 'approved_by', 'approved_at', 'rejection_reason',
])]
class Report extends Model
{
    use SoftDeletes;

    protected function casts(): array
    {
        return [
            'report_date' => 'date:Y-m-d',
            'status' => ReportStatus::class,
            'version' => 'integer',
            'sales_revenue' => 'decimal:2',
            'submitted_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'approved_at' => 'datetime',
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

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by')->withTrashed();
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by')->withTrashed();
    }

    public function items(): HasMany
    {
        return $this->hasMany(ReportItem::class)->orderBy('line_no');
    }

    public function approvals(): HasMany
    {
        return $this->hasMany(ReportApproval::class)->orderBy('id');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(ReportAttachment::class);
    }

    /** Restrict to reports in branches the user is allowed to see (branch isolation). */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        $ids = $user->accessibleBranchIds();

        return $ids === null ? $query : $query->whereIn('reports.branch_id', $ids);
    }
}
