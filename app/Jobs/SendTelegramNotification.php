<?php

namespace App\Jobs;

use App\Enums\NotificationType;
use App\Enums\TelegramGroupType;
use App\Enums\TelegramLogStatus;
use App\Models\TelegramLog;
use App\Services\ReportAggregator;
use App\Services\ReportExporter;
use App\Services\Telegram\TelegramClient;
use App\Services\Telegram\TelegramMessageBuilder;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

class SendTelegramNotification implements ShouldQueue
{
    use Queueable;

    public int $tries = 4;

    /** @var list<int> */
    public array $backoff = [60, 300, 900];

    public function __construct(public int $logId) {}

    public function handle(
        ReportAggregator $aggregator,
        ReportExporter $exporter,
        TelegramMessageBuilder $builder,
        TelegramClient $client,
    ): void {
        if (! $this->claim()) {
            return; // Already sent or being sent by another worker.
        }

        $log = TelegramLog::with(['group', 'branch'])->findOrFail($this->logId);

        try {
            $summary = $this->summary($log, $aggregator);
            $branchName = $log->branch?->name;
            $title = $exporter->title($summary, $branchName);
            $text = match ($log->notification_type) {
                NotificationType::DailyConsolidated => $builder->dailyConsolidated($summary),
                NotificationType::DailyBranch, NotificationType::MonthlyBranch => $builder->branch($summary),
            };

            // Steps already delivered in an earlier attempt are not repeated.
            $progress = $log->message_ids ?? [];
            if (! isset($progress['message'])) {
                $progress['message'] = $client->sendMessage($log->chat_id, $text);
                $log->update(['message_ids' => $progress]);
            }
            if ($log->group->send_excel && ! isset($progress['excel'])) {
                $progress['excel'] = $client->sendDocument($log->chat_id, $exporter->excel($summary, $title), str($title)->slug().'.xlsx', $title);
                $log->update(['message_ids' => $progress]);
            }
            if ($log->group->send_pdf && ! isset($progress['pdf'])) {
                $progress['pdf'] = $client->sendDocument($log->chat_id, $exporter->pdf($summary, $title), str($title)->slug().'.pdf', $title);
                $log->update(['message_ids' => $progress]);
            }

            $log->update(['status' => TelegramLogStatus::Sent, 'sent_at' => now(), 'error' => null]);
        } catch (Throwable $e) {
            $log->update(['status' => TelegramLogStatus::Failed, 'error' => mb_substr($e->getMessage(), 0, 2000)]);

            throw $e;
        }
    }

    public function failed(?Throwable $e): void
    {
        TelegramLog::whereKey($this->logId)
            ->where('status', '!=', TelegramLogStatus::Sent->value)
            ->update(['status' => TelegramLogStatus::Failed->value, 'error' => mb_substr((string) $e?->getMessage(), 0, 2000)]);
    }

    /** Atomically move the log to SENDING so concurrent workers can never double-send. */
    private function claim(): bool
    {
        return (bool) TelegramLog::whereKey($this->logId)
            ->where(function ($q) {
                $q->whereIn('status', [TelegramLogStatus::Pending->value, TelegramLogStatus::Failed->value])
                    ->orWhere(fn ($q) => $q->where('status', TelegramLogStatus::Sending->value)
                        ->where('updated_at', '<', now()->subMinutes(15)));
            })
            ->update([
                'status' => TelegramLogStatus::Sending->value,
                'attempts' => DB::raw('attempts + 1'),
                'updated_at' => now(),
            ]);
    }

    private function summary(TelegramLog $log, ReportAggregator $aggregator): array
    {
        $group = $log->group;
        if (! $group || ! $group->is_active) {
            throw new RuntimeException('Telegram group is missing or inactive.');
        }

        // Branch isolation guard: a branch group may only ever receive its own branch.
        if ($log->notification_type !== NotificationType::DailyConsolidated) {
            if ($group->type !== TelegramGroupType::Branch || ! $log->branch_id || $group->branch_id !== $log->branch_id) {
                throw new RuntimeException('Branch notification does not match the group branch.');
            }
        } elseif ($group->type !== TelegramGroupType::Management) {
            throw new RuntimeException('Consolidated reports can only be sent to management groups.');
        }

        return match ($log->notification_type) {
            NotificationType::DailyConsolidated => $aggregator->daily(CarbonImmutable::parse($log->period)),
            NotificationType::DailyBranch => $aggregator->daily(CarbonImmutable::parse($log->period), [$log->branch_id]),
            NotificationType::MonthlyBranch => $aggregator->monthly(CarbonImmutable::parse($log->period.'-01'), [$log->branch_id]),
        };
    }
}
