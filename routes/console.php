<?php

use App\Services\ScheduleRunner;
use App\Services\Telegram\TelegramDispatcher;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('reports:run-schedules', function (ScheduleRunner $runner) {
    foreach ($runner->runDue() as $line) {
        $this->info($line);
    }
})->purpose('Run due daily / monthly Telegram report schedules');

Artisan::command('reports:send-daily {--date= : Report date (Y-m-d), defaults to today}', function (TelegramDispatcher $dispatcher) {
    $date = CarbonImmutable::parse($this->option('date') ?: 'today');
    $result = $dispatcher->daily($date);
    $this->info("Daily {$date->format('Y-m-d')}: queued {$result['queued']}, skipped {$result['skipped']} (already sent or queued).");
})->purpose('Queue daily consolidated and branch Telegram reports');

Artisan::command('reports:send-monthly {--month= : Month (Y-m), defaults to the current month}', function (TelegramDispatcher $dispatcher) {
    $month = CarbonImmutable::parse(($this->option('month') ?: now()->format('Y-m')).'-01');
    $result = $dispatcher->monthly($month);
    $this->info("Monthly {$month->format('Y-m')}: queued {$result['queued']}, skipped {$result['skipped']} (already sent or queued).");
})->purpose('Queue monthly branch Telegram reports');

// Schedule times (default 21:00 daily, last day of month for monthly) live in report_schedules
// and are editable from System Settings, so the scheduler only needs to check every minute.
Schedule::command('reports:run-schedules')->everyMinute()->withoutOverlapping();
Schedule::command('queue:prune-failed --hours=720')->daily();
