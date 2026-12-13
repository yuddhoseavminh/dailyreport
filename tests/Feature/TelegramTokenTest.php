<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Setting;
use App\Models\TelegramLog;
use App\Models\User;
use App\Services\Telegram\TelegramClient;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class TelegramTokenTest extends TestCase
{
    private const TOKEN = '123456789:AAHdqTcvCH1vGWJxfSeofSAs0K5PALDsaw';

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.telegram.bot_token' => null]);
        $this->admin = $this->userWithRole('super_admin');
    }

    private function fakeTelegram(bool $valid = true): void
    {
        Http::fake(['api.telegram.org/*' => $valid
            ? Http::response(['ok' => true, 'result' => ['id' => 123456789, 'username' => 'ky_report_bot', 'first_name' => 'KY Bot', 'message_id' => 7]])
            : Http::response(['ok' => false, 'description' => 'Unauthorized'], 401)]);
    }

    public function test_admin_sets_token_which_is_verified_encrypted_and_never_returned(): void
    {
        $this->fakeTelegram();

        $response = $this->actingAs($this->admin)->putJson('/api/telegram/token', ['token' => self::TOKEN])
            ->assertOk()
            ->assertJsonPath('configured', true)
            ->assertJsonPath('source', 'settings')
            ->assertJsonPath('masked_token', '123456789…Dsaw')
            ->assertJsonPath('bot.username', 'ky_report_bot');
        $this->assertStringNotContainsString(self::TOKEN, $response->getContent());

        // Stored encrypted, not in plain text.
        $raw = DB::table('settings')->where('key', TelegramClient::SETTING_KEY)->value('value');
        $this->assertNotEmpty($raw);
        $this->assertStringNotContainsString(self::TOKEN, $raw);

        // Never exposed by other endpoints.
        foreach (['/api/telegram/status', '/api/settings', '/api/auth/me', '/api/audit-logs'] as $url) {
            $this->assertStringNotContainsString(self::TOKEN, $this->actingAs($this->admin)->getJson($url)->getContent(), $url);
        }
        $this->assertDatabaseHas('audit_logs', ['action' => 'telegram.token_updated']);

        // The client now sends with the saved token.
        app(TelegramClient::class)->sendMessage('-100', 'hello');
        Http::assertSent(fn (Request $r) => str_contains($r->url(), '/bot'.self::TOKEN.'/sendMessage'));
    }

    public function test_invalid_tokens_are_rejected_and_not_saved(): void
    {
        $this->actingAs($this->admin)->putJson('/api/telegram/token', ['token' => 'not-a-token'])->assertJsonValidationErrors('token');

        $this->fakeTelegram(valid: false);
        $this->actingAs($this->admin)->putJson('/api/telegram/token', ['token' => self::TOKEN])->assertUnprocessable();

        $this->assertNull(Setting::get(TelegramClient::SETTING_KEY));
        $this->assertFalse(app(TelegramClient::class)->isConfigured());
    }

    public function test_removing_the_saved_token_falls_back_to_env(): void
    {
        $this->fakeTelegram();
        $this->actingAs($this->admin)->putJson('/api/telegram/token', ['token' => self::TOKEN])->assertOk();

        config(['services.telegram.bot_token' => '987654321:EnvTokenEnvTokenEnvTokenEnvToken12']);
        $this->actingAs($this->admin)->deleteJson('/api/telegram/token')->assertOk()->assertJsonPath('source', 'env');

        config(['services.telegram.bot_token' => null]);
        $this->actingAs($this->admin)->getJson('/api/telegram/status')->assertJsonPath('configured', false)->assertJsonPath('source', null);
    }

    public function test_status_reports_deliveries_stuck_in_pending(): void
    {
        $log = fn (string $status, int $minutesAgo) => TelegramLog::forceCreate([
            'dedupe_key' => uniqid(), 'chat_id' => '-1', 'notification_type' => 'DAILY_CONSOLIDATED', 'period' => '2026-12-12',
            'status' => $status, 'created_at' => now()->subMinutes($minutesAgo), 'updated_at' => now(),
        ]);
        $log('PENDING', 5);   // stuck: no worker picked it up
        $log('PENDING', 0);   // just queued: not stuck yet
        $log('SENT', 10);

        $this->actingAs($this->admin)->getJson('/api/telegram/status')->assertJsonPath('stuck_pending', 1);
    }

    public function test_only_telegram_managers_can_change_the_token(): void
    {
        $staff = $this->userWithRole('staff', [Branch::factory()->create()]);

        $this->actingAs($staff)->putJson('/api/telegram/token', ['token' => self::TOKEN])->assertForbidden();
        $this->actingAs($staff)->deleteJson('/api/telegram/token')->assertForbidden();
    }
}
