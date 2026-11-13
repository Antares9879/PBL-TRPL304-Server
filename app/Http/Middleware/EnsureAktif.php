<?php

namespace App\Http\Middleware;

use App\Support\ApiResponse;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Menolak token milik akun non_aktif (token yang masih beredar, atau status diubah di luar aplikasi).
 * 401 (bukan 403) agar klien memperlakukannya sebagai sesi berakhir dan logout.
 * Tanpa query tambahan: user sudah dimuat oleh auth:sanctum.
 */
class EnsureAktif
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user !== null && ! $user->isAktif()) {
            return ApiResponse::error('Akun dinonaktifkan', [], 401);
        }

        return $next($request);
    }
}
