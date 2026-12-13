<?php

namespace App\Services;

use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;

class AuditLogger
{
    /** Attributes never written to the audit trail. */
    private const HIDDEN = ['password', 'remember_token', 'updated_at', 'created_at'];

    /**
     * @param  array<string, mixed>|null  $old
     * @param  array<string, mixed>|null  $new
     */
    public static function log(
        string $action,
        ?Model $subject = null,
        ?array $old = null,
        ?array $new = null,
        ?string $description = null,
        ?int $branchId = null,
    ): AuditLog {
        $request = request();
        $user = auth()->user();

        return AuditLog::create([
            'user_id' => $user?->getAuthIdentifier(),
            'branch_id' => $branchId ?? ($subject?->getAttribute('branch_id')),
            'action' => $action,
            'auditable_type' => $subject ? class_basename($subject) : null,
            'auditable_id' => $subject?->getKey(),
            'description' => $description,
            'old_values' => $old === null ? null : Arr::except($old, self::HIDDEN),
            'new_values' => $new === null ? null : Arr::except($new, self::HIDDEN),
            'ip_address' => $request?->ip(),
            'user_agent' => $request ? substr((string) $request->userAgent(), 0, 255) : null,
        ]);
    }

    /** Record only the attributes that actually changed on a just-saved model. */
    public static function changes(string $action, Model $model, ?string $description = null): ?AuditLog
    {
        $changes = Arr::except($model->getChanges(), self::HIDDEN);
        if ($changes === []) {
            return null;
        }

        $old = array_intersect_key($model->getPrevious(), $changes);

        return self::log($action, $model, $old, $changes, $description);
    }
}
