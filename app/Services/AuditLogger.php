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

        $abaikan = ['id', 'created_at', 'updated_at', 'alasan'];
        $kritikal = ['sire_id', 'dam_id', 'status', 'status_verifikasi'];
        $berubah = [];
        foreach ($newData ?? [] as $k => $v) {
            if (! in_array($k, $abaikan, true) && ($oldData[$k] ?? null) !== $v) {
                $berubah[] = $k;
            }
        }
        $detail = ['changed_fields' => $berubah];
        if (array_key_exists('alasan', $newData ?? [])) {
            $detail['alasan'] = $newData['alasan'];
        }

        foreach (array_intersect($berubah, $kritikal) as $k) {
            $detail['perubahan'][$k] = ['old' => $oldData[$k] ?? null, 'new' => $newData[$k]];
        }

        self::log($action, $objectTable, $objectId, 'success', $detail, $user?->id, null, $action === 'create' ? 201 : 200);

    }

    /**
     * Log an action to the audit log.
     *
     * @param  array<string, mixed>  $detail
     */
    public static function log(
        string $action, string $objectTable, ?int $objectId = null, string $result = 'success',
        array $detail = [], ?int $actorUserId = null, ?string $eventType = null, ?int $statusCode = null,
    ): void {
        if ($actorUserId === null && Auth::check()) {
            $actorUserId = Auth::id();
        }
        // queue worker/CLI tidak punya konteks HTTP; unit test tetap memakai request()
        $req = (app()->runningInConsole() && ! app()->runningUnitTests()) ? null : request();
        $bersih = self::sanitizeDetail($detail);

        AuditLog::create([
            'actor_user_id' => $actorUserId,
            'event_type' => $eventType ?? self::eventTypeDari($action),
            'action' => $action,
            'object_table' => $objectTable,
            'object_id' => $objectId,
            'route' => $req?->path(),
            'method' => $req?->method(),
            'result' => $result,
            'status_code' => $statusCode,
            'request_id' => $req?->header('X-Request-ID'),
            'ip_address' => $req?->ip(),
            'detail' => $bersih !== [] ? $bersih : null,
        ]);
    }

    private static function eventTypeDari(string $action): ?string
    {
        return match ($action) {
            'login' => 'LOGIN_SUCCESS', 'login_failed' => 'LOGIN_FAILED', 'logout' => 'LOGOUT',
            'create', 'laporkan_kelahiran' => 'DATA_INSERT',
            'update', 'verify' => 'DATA_UPDATE',
            'deactivate', 'delete' => 'DATA_DELETE',
            'access_denied' => 'UNAUTHORIZED_ACTION', 'role_change' => 'ROLE_CHANGED',
            'bulk_import' => 'BULK_IMPORT',
            default => null,
        };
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
