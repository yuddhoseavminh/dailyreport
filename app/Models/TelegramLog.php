<?php

namespace App\Models;

use App\Enums\NotificationType;
use App\Enums\TelegramLogStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'dedupe_key', 'telegram_group_id', 'branch_id', 'chat_id', 'notification_type', 'period',
    'status', 'attempts', 'message_ids', 'error', 'triggered_by', 'sent_at',
])]
class TelegramLog extends Model
{
    protected function casts(): array
    {
        return [
            'notification_type' => NotificationType::class,
            'status' => TelegramLogStatus::class,
            'message_ids' => 'array',
            'attempts' => 'integer',
            'sent_at' => 'datetime',
        ];
    }

    public static function dedupeKey(NotificationType $type, string $period, ?int $branchId, int $groupId): string
    {
        return implode('|', [$type->value, $period, $branchId ?? 'ALL', $groupId]);
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(TelegramGroup::class, 'telegram_group_id')->withTrashed();
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class)->withTrashed();
    }
}
