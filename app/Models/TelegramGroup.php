<?php

namespace App\Models;

use App\Enums\TelegramGroupType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['name', 'chat_id', 'type', 'branch_id', 'report_types', 'send_excel', 'send_pdf', 'is_active'])]
class TelegramGroup extends Model
{
    use SoftDeletes;

    public const REPORT_TYPES = ['DAILY', 'MONTHLY'];

    protected function casts(): array
    {
        return [
            'type' => TelegramGroupType::class,
            'report_types' => 'array',
            'send_excel' => 'boolean',
            'send_pdf' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function logs(): HasMany
    {
        return $this->hasMany(TelegramLog::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function receives(string $reportType): bool
    {
        return in_array($reportType, $this->report_types ?? [], true);
    }
}
