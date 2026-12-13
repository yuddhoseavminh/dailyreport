<?php

namespace App\Http\Controllers\Api;

use App\Enums\TelegramGroupType;
use App\Enums\TelegramLogStatus;
use App\Http\Controllers\Controller;
use App\Models\TelegramGroup;
use App\Models\TelegramLog;
use App\Services\AuditLogger;
use App\Services\Telegram\TelegramClient;
use App\Services\Telegram\TelegramDispatcher;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Throwable;

class TelegramController extends Controller
{
    public function status(TelegramClient $client): JsonResponse
    {
        // Reports whether a bot is configured; the token itself never leaves the server.
        $bot = null;
        $error = null;
        if ($client->isConfigured()) {
            try {
                $bot = collect($client->getMe())->only(['id', 'username', 'first_name']);
            } catch (Throwable $e) {
                $error = $e->getMessage();
            }
        }

        return response()->json([
            'configured' => $client->isConfigured(),
            'source' => $client->tokenSource(),
            'masked_token' => $client->maskedToken(),
            'bot' => $bot,
            'error' => $error,
            // Deliveries waiting over a minute usually mean no queue worker is running.
            'stuck_pending' => TelegramLog::where('status', TelegramLogStatus::Pending->value)
                ->where('created_at', '<', now()->subMinute())
                ->count(),
        ]);
    }

    /** Save a bot token entered by an admin. It is verified with Telegram first and stored encrypted. */
    public function updateToken(Request $request, TelegramClient $client): JsonResponse
    {
        $token = trim((string) $request->validate([
            'token' => ['required', 'string', 'max:100', 'regex:/^\d{5,}:[A-Za-z0-9_-]{30,}$/'],
        ], ['token.regex' => 'This does not look like a bot token. It should look like 123456789:AA… (from @BotFather).'])['token']);

        try {
            $bot = $client->getMe($token);
        } catch (Throwable $e) {
            return response()->json(['message' => 'Telegram rejected this token: '.$e->getMessage(), 'errors' => ['token' => ['Telegram rejected this token.']]], 422);
        }

        TelegramClient::storeToken($token);
        // Never log the token itself.
        AuditLogger::log('telegram.token_updated', null, null, ['bot' => $bot['username'] ?? null]);

        return $this->status($client);
    }

    public function removeToken(TelegramClient $client): JsonResponse
    {
        TelegramClient::storeToken(null);
        AuditLogger::log('telegram.token_removed');

        return $this->status($client);
    }

    public function groups(): JsonResponse
    {
        return response()->json(TelegramGroup::with('branch:id,code,name')->orderBy('type')->orderBy('name')->get());
    }

    public function storeGroup(Request $request): JsonResponse
    {
        $group = TelegramGroup::create($this->validated($request));
        AuditLogger::log('telegram_group.created', $group, null, $group->toArray());

        return response()->json($group->load('branch:id,code,name'), 201);
    }

    public function updateGroup(Request $request, TelegramGroup $group): JsonResponse
    {
        $group->update($this->validated($request, $group));
        AuditLogger::changes('telegram_group.updated', $group);

        return response()->json($group->load('branch:id,code,name'));
    }

    public function destroyGroup(TelegramGroup $group): JsonResponse
    {
        $group->update(['is_active' => false]);
        $group->delete();
        AuditLogger::log('telegram_group.deleted', $group, $group->only(['name', 'chat_id']), null);

        return response()->json(['ok' => true]);
    }

    public function testGroup(TelegramGroup $group, TelegramClient $client): JsonResponse
    {
        try {
            $client->sendMessage($group->chat_id, '✅ KneaYerng Reporting System: test message for <b>'.e($group->name).'</b>.');
        } catch (Throwable $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['ok' => true]);
    }

    public function logs(Request $request): JsonResponse
    {
        return response()->json(TelegramLog::query()
            ->with(['group:id,name,type', 'branch:id,name'])
            ->when($request->input('status'), fn ($q, $v) => $q->where('status', $v))
            ->when($request->input('notification_type'), fn ($q, $v) => $q->where('notification_type', $v))
            ->when($request->input('period'), fn ($q, $v) => $q->where('period', 'like', "$v%"))
            ->latest('id')
            ->paginate($request->integer('per_page', 30)));
    }

    public function retry(TelegramLog $log, TelegramDispatcher $dispatcher): JsonResponse
    {
        if (! $dispatcher->retry($log)) {
            return response()->json(['message' => 'Only failed notifications can be retried.'], 422);
        }
        AuditLogger::log('telegram.retry', $log, null, ['dedupe_key' => $log->dedupe_key]);

        return response()->json(['ok' => true]);
    }

    public function send(Request $request, TelegramDispatcher $dispatcher): JsonResponse
    {
        $data = $request->validate([
            'type' => ['required', 'in:DAILY,MONTHLY'],
            'date' => ['required_if:type,DAILY', 'nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'month' => ['required_if:type,MONTHLY', 'nullable', 'date_format:Y-m'],
        ]);

        $result = $data['type'] === 'DAILY'
            ? $dispatcher->daily(CarbonImmutable::parse($data['date']), $request->user())
            : $dispatcher->monthly(CarbonImmutable::parse($data['month'].'-01'), $request->user());
        AuditLogger::log('telegram.manual_send', null, null, $data + $result);

        return response()->json($result);
    }

    private function validated(Request $request, ?TelegramGroup $group = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'chat_id' => ['required', 'string', 'max:50', 'regex:/^-?\d+$|^@[A-Za-z0-9_]{5,}$/', Rule::unique('telegram_groups')->ignore($group)],
            'type' => ['required', Rule::enum(TelegramGroupType::class)],
            'branch_id' => [
                'nullable', 'integer', 'required_if:type,BRANCH', 'prohibited_if:type,MANAGEMENT',
                Rule::exists('branches', 'id')->whereNull('deleted_at'),
            ],
            'report_types' => ['required', 'array', 'min:1'],
            'report_types.*' => [Rule::in(TelegramGroup::REPORT_TYPES)],
            'send_excel' => ['boolean'],
            'send_pdf' => ['boolean'],
            'is_active' => ['boolean'],
        ]);
        $data['report_types'] = array_values(array_unique($data['report_types']));

        return $data;
    }
}
