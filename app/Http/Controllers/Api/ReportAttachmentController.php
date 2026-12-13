<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Report;
use App\Models\ReportAttachment;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportAttachmentController extends Controller
{
    public function store(Request $request, Report $report): JsonResponse
    {
        Gate::authorize('update', $report);
        $request->validate([
            'file' => ['required', 'file', 'max:10240', 'mimes:jpg,jpeg,png,webp,pdf,xlsx,xls,csv'],
        ]);

        $file = $request->file('file');
        $attachment = $report->attachments()->create([
            'uploaded_by' => $request->user()->id,
            'disk' => 'local',
            'path' => $file->store("report-attachments/{$report->id}", 'local'),
            'original_name' => mb_substr($file->getClientOriginalName(), 0, 255),
            'mime_type' => $file->getMimeType(),
            'size' => $file->getSize(),
        ]);
        AuditLogger::log('report.attachment_added', $report, null, ['attachment' => $attachment->original_name]);

        return response()->json($attachment->only(['id', 'original_name', 'mime_type', 'size', 'created_at']), 201);
    }

    public function show(Report $report, ReportAttachment $attachment): StreamedResponse
    {
        Gate::authorize('view', $report);
        abort_unless($attachment->report_id === $report->id, 404);

        return Storage::disk($attachment->disk)->download($attachment->path, $attachment->original_name);
    }

    public function destroy(Report $report, ReportAttachment $attachment): JsonResponse
    {
        Gate::authorize('update', $report);
        abort_unless($attachment->report_id === $report->id, 404);

        Storage::disk($attachment->disk)->delete($attachment->path);
        $attachment->delete();
        AuditLogger::log('report.attachment_removed', $report, ['attachment' => $attachment->original_name], null);

        return response()->json(['ok' => true]);
    }
}
