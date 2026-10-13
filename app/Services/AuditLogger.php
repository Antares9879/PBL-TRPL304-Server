<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Support\Facades\Auth;

class AuditLogger
{
    /**
     * Log a model change to the audit log.
     *
     * @param  array<string, mixed>|null  $oldData
     * @param  array<string, mixed>|null  $newData
     */
    public function logModelChange(
        ?User $user,
        string $action,
        string $objectTable,
        ?int $objectId = null,
        ?array $oldData = null,
        ?array $newData = null
    ): void {
        $detail = $newData ?? [];

        if ($oldData !== null) {
            $detail['old'] = $oldData;
        }

        self::log($action, $objectTable, $objectId, 'success', $detail, $user?->id);
    }

    /**
     * Log an action to the audit log.
     *
     * @param  array<string, mixed>  $detail
     */
    public static function log(
        string $action,
        string $objectTable,
        ?int $objectId = null,
        string $result = 'success',
        array $detail = [],
        ?int $actorUserId = null
    ): void {
        // Get actor user ID from authenticated user if not provided
        if ($actorUserId === null && Auth::check()) {
            $actorUserId = Auth::id();
        }

        // Sanitize detail: never store password/hash/token
        $sanitizedDetail = self::sanitizeDetail($detail);

        AuditLog::create([
            'actor_user_id' => $actorUserId,
            'action' => $action,
            'object_table' => $objectTable,
            'object_id' => $objectId,
            'result' => $result,
            'detail' => ! empty($sanitizedDetail) ? $sanitizedDetail : null,
        ]);
    }

    /**
     * Sanitize detail to remove sensitive information.
     */
    private static function sanitizeDetail(array $detail): array
    {
        $sensitiveKeys = ['password', 'password_hash', 'token', 'access_token', 'api_token'];

        foreach ($sensitiveKeys as $key) {
            if (isset($detail[$key])) {
                $detail[$key] = '[REDACTED]';
            }
        }

        return $detail;
    }
}
