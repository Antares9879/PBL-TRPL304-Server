<?php

namespace App\Services;

use App\Models\AuditLog;
use Illuminate\Support\Facades\Auth;

class AuditLogger
{
    /**
     * Log an action to the audit log.
     *
     * @param string $action
     * @param string $objectTable
     * @param int|null $objectId
     * @param string $result
     * @param array $detail
     * @param int|null $actorUserId
     * @return void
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
            'detail' => !empty($sanitizedDetail) ? json_encode($sanitizedDetail) : null,
        ]);
    }

    /**
     * Sanitize detail to remove sensitive information.
     *
     * @param array $detail
     * @return array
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
