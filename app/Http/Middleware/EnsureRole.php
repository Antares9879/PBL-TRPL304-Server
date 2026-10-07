<?php

namespace App\Http\Middleware;

use App\Support\ApiResponse;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureRole
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     * @param  string  ...$roles
     */
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        // Check if user is authenticated
        if (!$request->user()) {
            return ApiResponse::error('Tidak terautentikasi', [], 401);
        }

        // Get user's role
        $userRole = $request->user()->role;

        // Check if user's role is in the allowed roles
        if (!in_array($userRole->value ?? $userRole, $roles)) {
            return ApiResponse::error('Anda tidak memiliki akses untuk aksi ini', [], 403);
        }

        return $next($request);
    }
}
