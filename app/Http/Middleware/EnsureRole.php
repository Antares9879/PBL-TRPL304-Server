<?php

namespace App\Http\Middleware;

use App\Services\AuditLogger;
use App\Support\ApiResponse;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureRole
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        // Check if user is authenticated
        if (! $request->user()) {
            return ApiResponse::error('Tidak terautentikasi', [], 401);
        }

        // Get user's role
        $userRole = $request->user()->role;

        // Check if user's role is in the allowed roles
        if (! in_array($userRole->value ?? $userRole, $roles)) {
            try {
                AuditLogger::log(
                    action: 'access_denied',
                    objectTable: $request->segment(3) ?? 'unknown',
                    objectId: ctype_digit((string) $request->route('id')) ? (int) $request->route('id') : null,
                    result: 'denied',
                    detail: ['required_roles' => $roles, 'actor_role' => $userRole->value ?? $userRole],
                    actorUserId: $request->user()->id,
                    eventType: 'UNAUTHORIZED_ACTION',
                    statusCode: 403,
                );
            } catch (\Throwable $e) {
                report($e); // kegagalan audit tidak boleh mengubah keputusan penolakan
            }

            return ApiResponse::error('Anda tidak memiliki akses untuk aksi ini', [], 403);
        }

        return $next($request);
    }
}
