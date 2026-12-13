<?php

namespace App\Services;

use App\Models\ReportSchedule;
use App\Services\Telegram\TelegramDispatcher;
use Carbon\CarbonImmutable;
use Throwable;

/**
 * Runs the configurable report schedules (report_schedules table).
 * Invoked every minute by the Laravel scheduler; each schedule runs at most once per period.
 */
class ScheduleRunner
{
    public function __construct(private TelegramDispatcher $dispatcher) {}

    /** @return list<string> human-readable log lines */
    public function runDue(?CarbonImmutable $now = null): array
    {
        $out = [];
        foreach (ReportSchedule::where('is_active', true)->get() as $schedule) {
            $local = ($now ?? CarbonImmutable::now())->setTimezone($schedule->timezone);
            $period = $this->duePeriod($schedule, $local);
            if ($period === null) {
                continue;
            }

            // Claim the period first so overlapping scheduler runs cannot both fire.
            $claimed = ReportSchedule::whereKey($schedule->id)
                ->where(fn ($q) => $q->whereNull('last_period')->orWhere('last_period', '!=', $period))
                ->update(['last_period' => $period, 'last_run_at' => now(), 'last_status' => 'RUNNING']);
            if (! $claimed) {
                continue;
            }

            try {
                $result = $schedule->type === ReportSchedule::DAILY
                    ? $this->dispatcher->daily(CarbonImmutable::parse($period))
                    : $this->dispatcher->monthly(CarbonImmutable::parse($period.'-01'));
                $message = "queued {$result['queued']}, skipped {$result['skipped']}";
                $schedule->update(['last_status' => 'OK', 'last_message' => $message]);
                $out[] = "{$schedule->type} {$period}: {$message}";
            } catch (Throwable $e) {
                $schedule->update(['last_status' => 'FAILED', 'last_message' => mb_substr($e->getMessage(), 0, 1000)]);
                report($e);
                $out[] = "{$schedule->type} {$period}: FAILED {$e->getMessage()}";
            }
        }

        return $out;
    }

    /** The period this schedule should run for now, or null if it is not due. */
    public function duePeriod(ReportSchedule $schedule, CarbonImmutable $local): ?string
    {
        [$hour, $minute] = array_map('intval', explode(':', $schedule->run_time));
        $runAt = $local->setTime($hour, $minute);

        if ($schedule->type === ReportSchedule::MONTHLY) {
            // Runs on the last day of the month, after the configured time.
            if ($local->day !== $local->daysInMonth || $local->lt($runAt)) {
                return null;
            }
            $period = $local->format('Y-m');
        } else {
            if ($local->lt($runAt)) {
                return null;
            }
            $period = $local->format('Y-m-d');
        }

        return $schedule->last_period === $period ? null : $period;
    }
}
