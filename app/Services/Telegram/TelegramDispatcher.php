<?php

namespace App\Services\Telegram;

use App\Enums\NotificationType;
use App\Enums\TelegramGroupType;
use App\Enums\TelegramLogStatus;
use App\Jobs\SendTelegramNotification;
use App\Models\TelegramGroup;
use App\Models\TelegramLog;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Creates one telegram_logs row per (notification type, period, branch, group) and
 * queues delivery. The unique dedupe_key makes re-runs and parallel schedulers safe:
 * an existing row is never queued a second time (failed rows are retried explicitly).
 * Manual sends (a user is given) use their own keys so they never suppress the scheduled run.
 */
class TelegramDispatcher
{
    /** @return array{queued: int, skipped: int} */
    public function daily(CarbonImmutable $date, ?User $triggeredBy = null): array
    {
        $period = $date->format('Y-m-d');
        $groups = $this->groups('DAILY');

        $result = ['queued' => 0, 'skipped' => 0];
        foreach ($groups as $group) {
            $type = $group->type === TelegramGroupType::Management
                ? NotificationType::DailyConsolidated
                : NotificationType::DailyBranch;
            $this->queue($type, $period, $group, $triggeredBy, $result);
        }

        return $result;
    }

    /** @return array{queued: int, skipped: int} */
    public function monthly(CarbonImmutable $month, ?User $triggeredBy = null): array
    {
        $period = $month->format('Y-m');
        $result = ['queued' => 0, 'skipped' => 0];

        // Monthly reports go to branch groups only, each with its own branch's data.
        foreach ($this->groups('MONTHLY')->where('type', TelegramGroupType::Branch) as $group) {
            $this->queue(NotificationType::MonthlyBranch, $period, $group, $triggeredBy, $result);
        }

        return $result;
    }

    public function retry(TelegramLog $log): bool
    {
        $updated = TelegramLog::whereKey($log->id)
            ->where('status', TelegramLogStatus::Failed->value)
            ->update(['status' => TelegramLogStatus::Pending->value, 'error' => null]);

        if ($updated) {
            SendTelegramNotification::dispatch($log->id);
        }

        return (bool) $updated;
    }

    /** @return Collection<int, TelegramGroup> */
    private function groups(string $reportType): Collection
    {
        return TelegramGroup::active()
            ->with('branch')
            ->get()
            ->filter(fn (TelegramGroup $g) => $g->receives($reportType))
            // A branch group must point at an active branch, otherwise it is skipped.
            ->filter(fn (TelegramGroup $g) => $g->type === TelegramGroupType::Management
                || ($g->branch && $g->branch->is_active))
            ->values();
    }

    /** @param array{queued: int, skipped: int} $result */
    private function queue(NotificationType $type, string $period, TelegramGroup $group, ?User $by, array &$result): void
    {
        $branchId = $type === NotificationType::DailyConsolidated ? null : $group->branch_id;

        $key = TelegramLog::dedupeKey($type, $period, $branchId, $group->id);
        if ($by) {
            // Manual "Send now" never blocks the scheduled delivery for the same period;
            // the minute stamp only guards against an accidental double click.
            $key = 'MANUAL:'.now()->format('YmdHi').'|'.$key;
        }

        $log = TelegramLog::createOrFirst(
            ['dedupe_key' => $key],
            [
                'telegram_group_id' => $group->id,
                'branch_id' => $branchId,
                'chat_id' => $group->chat_id,
                'notification_type' => $type,
                'period' => $period,
                'status' => TelegramLogStatus::Pending,
                'triggered_by' => $by?->id,
            ],
        );

        if (! $log->wasRecentlyCreated) {
            $result['skipped']++;

            return;
        }

        SendTelegramNotification::dispatch($log->id);
        $result['queued']++;
    }
}
