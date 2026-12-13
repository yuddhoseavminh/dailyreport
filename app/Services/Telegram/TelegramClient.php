<?php

namespace App\Services\Telegram;

use App\Models\Setting;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Thin wrapper over the Telegram Bot API.
 * The bot token lives only on the server: set by an admin in the UI (stored encrypted in
 * settings.telegram_bot_token) or, as a fallback, TELEGRAM_BOT_TOKEN in .env. It is never returned to the browser.
 */
class TelegramClient
{
    public const SETTING_KEY = 'telegram_bot_token';

    private const MAX_MESSAGE = 4000;

    public function isConfigured(): bool
    {
        return filled($this->token());
    }

    /** 'settings' when set by an admin, 'env' when from .env, null when missing. */
    public function tokenSource(): ?string
    {
        return $this->storedToken() ? 'settings' : (filled(config('services.telegram.bot_token')) ? 'env' : null);
    }

    /** A masked form that is safe to show in the UI, e.g. 123456…ab9F. */
    public function maskedToken(): ?string
    {
        $token = $this->token();

        return $token ? explode(':', $token)[0].'…'.substr($token, -4) : null;
    }

    public static function storeToken(?string $token): void
    {
        Setting::putMany([self::SETTING_KEY => $token ? Crypt::encryptString($token) : null]);
    }

    private function token(): ?string
    {
        return $this->storedToken() ?? (config('services.telegram.bot_token') ?: null);
    }

    private function storedToken(): ?string
    {
        $value = Setting::get(self::SETTING_KEY);
        if (! $value) {
            return null;
        }
        try {
            return Crypt::decryptString($value);
        } catch (DecryptException) {
            return null; // APP_KEY changed: the stored token must be entered again.
        }
    }

    /** @return list<int> message ids */
    public function sendMessage(string $chatId, string $html): array
    {
        $ids = [];
        foreach ($this->chunk($html) as $part) {
            $response = $this->request()->asForm()->post($this->url('sendMessage'), [
                'chat_id' => $chatId,
                'text' => $part,
                'parse_mode' => 'HTML',
                'disable_web_page_preview' => true,
            ]);
            $ids[] = $this->messageId($response);
        }

        return $ids;
    }

    public function sendDocument(string $chatId, string $path, string $filename, ?string $caption = null): int
    {
        $response = $this->request()
            ->attach('document', fopen($path, 'r'), $filename)
            ->post($this->url('sendDocument'), array_filter([
                'chat_id' => $chatId,
                'caption' => $caption,
            ]));

        return $this->messageId($response);
    }

    /**
     * Checks a token with Telegram. Pass $token to verify a new token before saving it.
     *
     * @return array<string, mixed>
     */
    public function getMe(?string $token = null): array
    {
        $response = $this->request($token)->get($this->url('getMe', $token));
        $this->assertOk($response);

        return $response->json('result');
    }

    private function request(?string $token = null)
    {
        if (! $token && ! $this->isConfigured()) {
            throw new RuntimeException('The Telegram bot token is not configured.');
        }

        return Http::timeout(30)->connectTimeout(10);
    }

    private function url(string $method, ?string $token = null): string
    {
        return rtrim(config('services.telegram.api_base'), '/').'/bot'.($token ?? $this->token()).'/'.$method;
    }

    private function messageId(Response $response): int
    {
        $this->assertOk($response);

        return (int) $response->json('result.message_id');
    }

    private function assertOk(Response $response): void
    {
        if (! $response->successful() || ! $response->json('ok')) {
            // Never include the request URL: it contains the bot token.
            throw new RuntimeException(sprintf(
                'Telegram API error (%d): %s',
                $response->status(),
                $response->json('description') ?? 'unknown error',
            ));
        }
    }

    /** Split long messages on line boundaries so HTML tags stay intact. @return list<string> */
    private function chunk(string $text): array
    {
        if (mb_strlen($text) <= self::MAX_MESSAGE) {
            return [$text];
        }

        $chunks = [];
        $current = '';
        foreach (explode("\n", $text) as $line) {
            if ($current !== '' && mb_strlen($current) + mb_strlen($line) + 1 > self::MAX_MESSAGE) {
                $chunks[] = $current;
                $current = '';
            }
            $current .= ($current === '' ? '' : "\n").$line;
        }
        if ($current !== '') {
            $chunks[] = $current;
        }

        return $chunks;
    }
}
