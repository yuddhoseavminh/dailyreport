<?php

namespace Tests\Feature;

use App\Enums\TelegramLogStatus;
use App\Jobs\SendTelegramNotification;
use App\Models\Branch;
use App\Models\ReportSchedule;
use App\Models\TelegramGroup;
use App\Models\TelegramLog;
use App\Services\ScheduleRunner;
use App\Services\Telegram\TelegramDispatcher;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class TelegramDeliveryTest extends TestCase
{
    private Branch $a;

    private Branch $b;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.telegram.bot_token' => 'TEST-TOKEN']);
        Storage::fake('local');

        $this->a = Branch::factory()->create(['name' => 'Alpha Branch']);
        $this->b = Branch::factory()->create(['name' => 'Bravo Branch']);
        TelegramGroup::create(['name' => 'Mgmt', 'chat_id' => '-100', 'type' => 'MANAGEMENT', 'report_types' => ['DAILY']]);
        TelegramGroup::create(['name' => 'A', 'chat_id' => '-101', 'type' => 'BRANCH', 'branch_id' => $this->a->id, 'report_types' => ['DAILY', 'MONTHLY']]);
        TelegramGroup::create(['name' => 'B', 'chat_id' => '-102', 'type' => 'BRANCH', 'branch_id' => $this->b->id, 'report_types' => ['DAILY', 'MONTHLY']]);
    }

    private function fakeTelegram(bool $fail = false): void
    {
        Http::fake(['api.telegram.org/*' => $fail
            ? Http::response(['ok' => false, 'description' => 'Bad Request: chat not found'], 400)
            : Http::response(['ok' => true, 'result' => ['message_id' => 1]])]);
    }

    public function test_daily_sends_consolidated_to_management_and_isolated_reports_to_branches(): void
    {
        $this->fakeTelegram();
        $product = $this->product();
        $this->makeReport($this->a, [$this->item($product, qty: 7)], today()->format('Y-m-d'));

        $result = app(TelegramDispatcher::class)->daily(CarbonImmutable::today());
        $this->assertSame(['queued' => 3, 'skipped' => 0], $result);

        $messages = Http::recorded()
            ->map(fn ($pair) => $pair[0])
            ->filter(fn (Request $r) => str_ends_with($r->url(), '/sendMessage'))
            ->mapWithKeys(fn (Request $r) => [$r['chat_id'] => $r['text']]);

        $this->assertStringContainsString('Alpha Branch', $messages['-100']);
        $this->assertStringContainsString('Bravo Branch', $messages['-100']);
        $this->assertStringContainsString('សាខាមិនទាន់រាយការណ៍', $messages['-100']);

        // Each branch group only ever sees its own branch.
        $this->assertStringContainsString('Alpha Branch', $messages['-101']);
        $this->assertStringNotContainsString('Bravo Branch', $messages['-101']);
        $this->assertStringContainsString('Bravo Branch', $messages['-102']);
        $this->assertStringNotContainsString('Alpha Branch', $messages['-102']);
        $this->assertStringContainsString('មិនទាន់រាយការណ៍', $messages['-102']);

        // Excel and PDF attachments were sent to each group.
        $docs = Http::recorded()->filter(fn ($pair) => str_ends_with($pair[0]->url(), '/sendDocument'));
        $this->assertCount(6, $docs);

        $this->assertSame(3, TelegramLog::where('status', 'SENT')->count());
    }

    public function test_duplicate_sends_are_prevented(): void
    {
        $this->fakeTelegram();
        $dispatcher = app(TelegramDispatcher::class);

        $dispatcher->daily(CarbonImmutable::today());
        $calls = count(Http::recorded());
        $second = $dispatcher->daily(CarbonImmutable::today());

        $this->assertSame(['queued' => 0, 'skipped' => 3], $second);
        $this->assertCount($calls, Http::recorded());
        $this->assertSame(3, TelegramLog::count());

        // Re-running the job for an already sent log does nothing.
        $log = TelegramLog::first();
        app()->call([new SendTelegramNotification($log->id), 'handle']);
        $this->assertCount($calls, Http::recorded());
    }

    public function test_manual_send_does_not_block_the_scheduled_delivery(): void
    {
        Queue::fake();
        $dispatcher = app(TelegramDispatcher::class);
        $admin = $this->userWithRole('super_admin');

        $this->assertSame(['queued' => 3, 'skipped' => 0], $dispatcher->daily(CarbonImmutable::today(), $admin));
        // Double click in the same minute is ignored.
        $this->assertSame(['queued' => 0, 'skipped' => 3], $dispatcher->daily(CarbonImmutable::today(), $admin));
        // The scheduled 21:00 run still delivers, exactly once.
        $this->assertSame(['queued' => 3, 'skipped' => 0], $dispatcher->daily(CarbonImmutable::today()));
        $this->assertSame(['queued' => 0, 'skipped' => 3], $dispatcher->daily(CarbonImmutable::today()));
    }

    public function test_messages_are_in_khmer_with_date_and_purchased_and_free_lists(): void
    {
        $this->fakeTelegram();
        $product = $this->product();
        $this->makeReport($this->a, [
            $this->item($product, 'PURCHASED', null, 7),
            $this->item($product, 'FREE', 'EXTERNAL', 2),
        ], '2026-12-12');

        app(TelegramDispatcher::class)->daily(CarbonImmutable::parse('2026-12-12'));
        $text = Http::recorded()->map(fn ($p) => $p[0])
            ->first(fn (Request $r) => str_ends_with($r->url(), '/sendMessage') && $r['chat_id'] === '-101')['text'];

        $this->assertStringContainsString('ថ្ងៃសៅរ៍ ទី12 ខែធ្នូ ឆ្នាំ2026', $text);
        $this->assertStringContainsString('ផលិតផលទិញ', $text);
        $this->assertStringContainsString('ផលិតផលឥតគិតថ្លៃ', $text);
        $this->assertStringContainsString($product->name.' — <b>7</b>', $text);
        $this->assertStringContainsString('ខាងក្រៅ 2', $text);
    }

    public function test_monthly_goes_only_to_branch_groups_with_own_data(): void
    {
        $this->fakeTelegram();
        $this->makeReport($this->b, [$this->item($this->product(), qty: 3)], today()->format('Y-m-d'));

        $result = app(TelegramDispatcher::class)->monthly(CarbonImmutable::today());

        $this->assertSame(['queued' => 2, 'skipped' => 0], $result);
        $this->assertSame(['-101', '-102'], TelegramLog::orderBy('chat_id')->pluck('chat_id')->all());
        $this->assertSame(['MONTHLY_BRANCH'], TelegramLog::pluck('notification_type')->map->value->unique()->values()->all());

        $text = Http::recorded()->map(fn ($p) => $p[0])
            ->first(fn (Request $r) => str_ends_with($r->url(), '/sendMessage') && $r['chat_id'] === '-101')['text'];
        $this->assertStringNotContainsString('Bravo', $text);
    }

    public function test_failed_delivery_is_logged_and_can_be_retried(): void
    {
        Queue::fake();
        app(TelegramDispatcher::class)->daily(CarbonImmutable::today());
        $log = TelegramLog::where('chat_id', '-101')->first();

        $failing = true;
        Http::fake(function () use (&$failing) {
            return $failing
                ? Http::response(['ok' => false, 'description' => 'Bad Request: chat not found'], 400)
                : Http::response(['ok' => true, 'result' => ['message_id' => 1]]);
        });
        try {
            app()->call([new SendTelegramNotification($log->id), 'handle']);
            $this->fail('Expected exception');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('chat not found', $e->getMessage());
            $this->assertStringNotContainsString('TEST-TOKEN', $e->getMessage());
        }
        $log->refresh();
        $this->assertSame(TelegramLogStatus::Failed, $log->status);
        $this->assertSame(1, $log->attempts);

        $admin = $this->userWithRole('super_admin');
        $this->actingAs($admin)->postJson("/api/telegram/logs/{$log->id}/retry")->assertOk();
        Queue::assertPushed(SendTelegramNotification::class, fn ($job) => $job->logId === $log->id);
        $this->assertSame(TelegramLogStatus::Pending, $log->fresh()->status);

        $failing = false;
        app()->call([new SendTelegramNotification($log->id), 'handle']);
        $this->assertSame(TelegramLogStatus::Sent, $log->fresh()->status);
        $this->actingAs($admin)->postJson("/api/telegram/logs/{$log->id}/retry")->assertUnprocessable();
    }

    public function test_inactive_groups_and_unsubscribed_types_are_skipped(): void
    {
        Queue::fake();
        TelegramGroup::where('chat_id', '-102')->update(['is_active' => false]);
        TelegramGroup::where('chat_id', '-101')->update(['report_types' => json_encode(['MONTHLY'])]);

        $this->assertSame(['queued' => 1, 'skipped' => 0], app(TelegramDispatcher::class)->daily(CarbonImmutable::today()));
        $this->assertSame(['-100'], TelegramLog::pluck('chat_id')->all());
    }

    public function test_schedule_runner_fires_daily_at_configured_time_once(): void
    {
        Queue::fake();
        $runner = app(ScheduleRunner::class);

        $this->assertSame([], $runner->runDue(CarbonImmutable::parse('2026-12-12 20:59', 'Asia/Phnom_Penh')));
        $out = $runner->runDue(CarbonImmutable::parse('2026-12-12 21:00', 'Asia/Phnom_Penh'));
        $this->assertSame(['DAILY 2026-12-12: queued 3, skipped 0'], $out);
        $this->assertSame([], $runner->runDue(CarbonImmutable::parse('2026-12-12 21:05', 'Asia/Phnom_Penh')));
        $this->assertSame('2026-12-12', ReportSchedule::where('type', 'DAILY')->value('last_period'));

        // Monthly runs only on the last day of the month.
        $out = $runner->runDue(CarbonImmutable::parse('2026-12-31 21:30', 'Asia/Phnom_Penh'));
        $this->assertContains('MONTHLY 2026-12: queued 2, skipped 0', $out);
    }

    public function test_group_validation_requires_branch_for_branch_groups(): void
    {
        $admin = $this->userWithRole('super_admin');

        $this->actingAs($admin)->postJson('/api/telegram/groups', [
            'name' => 'X', 'chat_id' => '-200', 'type' => 'BRANCH', 'report_types' => ['DAILY'],
        ])->assertJsonValidationErrors('branch_id');

        $this->actingAs($admin)->postJson('/api/telegram/groups', [
            'name' => 'X', 'chat_id' => '-200', 'type' => 'MANAGEMENT', 'branch_id' => $this->a->id, 'report_types' => ['DAILY'],
        ])->assertJsonValidationErrors('branch_id');

        $this->actingAs($admin)->postJson('/api/telegram/groups', [
            'name' => 'X', 'chat_id' => '-101', 'type' => 'BRANCH', 'branch_id' => $this->a->id, 'report_types' => ['DAILY'],
        ])->assertJsonValidationErrors('chat_id');
    }
}
