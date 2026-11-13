<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\User\GantiPasswordRequest;
use App\Services\UserService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

/**
 * Aksi akun milik pengguna sendiri (semua role). Controller terpisah dari AuthApiController (kode tim) agar
 * tidak mengedit berkas itu; bila tim mau, method ini boleh dipindah ke sana.
 */
class AkunApiController extends Controller
{
    public function gantiPassword(GantiPasswordRequest $request, UserService $service): JsonResponse
    {
        $service->gantiPassword($request->user(), $request->validated('password_lama'), $request->validated('password_baru'));

        return ApiResponse::success(['message' => 'Password berhasil diganti']);
    }
}
