<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\ReportSchedule;
use App\Models\Setting;
use App\Services\AuditLogger;
use App\Services\Telegram\TelegramClient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** System settings, report schedules and the audit log viewer. */
class SystemController extends Controller
{
    public function settings(): JsonResponse
    {
        return response()->json([
            'settings' => Setting::allWithDefaults(),
            'schedules' => ReportSchedule::orderBy('id')->get(),
            'environment' => [
                'timezone' => config('app.timezone'),
                'queue' => config('queue.default'),
                'telegram_configured' => app(TelegramClient::class)->isConfigured(),
            ],
        ]);
    }

    public function updateSettings(Request $request): JsonResponse
    {
        $data = $request->validate([
            'company_name' => ['required', 'string', 'max:100'],
            'report_number_prefix' => ['required', 'string', 'max:10', 'alpha_dash'],
            'default_locale' => ['required', 'in:en,km'],
            'require_approval' => ['required', 'in:0,1'],
        ]);

        $old = Setting::allWithDefaults();
        Setting::putMany($data);
        AuditLogger::log('settings.updated', null, $old, $data);

        return response()->json(['settings' => Setting::allWithDefaults()]);
    }

    public function updateSchedule(Request $request, ReportSchedule $schedule): JsonResponse
    {
        $data = $request->validate([
            'run_time' => ['required', 'date_format:H:i'],
            'is_active' => ['required', 'boolean'],
            'timezone' => ['sometimes', 'timezone:all'],
        ]);
        $schedule->update($data);
        AuditLogger::changes('schedule.updated', $schedule);

        return response()->json($schedule);
    }

    public function auditLogs(Request $request): JsonResponse
    {
        $request->validate(['from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d']]);
        $branchIds = $request->user()->accessibleBranchIds();

        return response()->json(AuditLog::query()
            ->with(['user:id,name', 'branch:id,name'])
            // Users limited to some branches only see entries of those branches.
            ->when($branchIds !== null, fn ($q) => $q->whereIn('branch_id', $branchIds))
            ->when($request->input('action'), fn ($q, $v) => $q->where('action', 'like', "$v%"))
            ->when($request->input('user_id'), fn ($q, $v) => $q->where('user_id', $v))
            ->when($request->input('auditable_type'), fn ($q, $v) => $q->where('auditable_type', $v))
            ->when($request->input('auditable_id'), fn ($q, $v) => $q->where('auditable_id', $v))
            ->when($request->input('from'), fn ($q, $v) => $q->where('created_at', '>=', $v.' 00:00:00'))
            ->when($request->input('to'), fn ($q, $v) => $q->where('created_at', '<=', $v.' 23:59:59'))
            ->latest('id')
            ->paginate($request->integer('per_page', 30)));
    }
}
