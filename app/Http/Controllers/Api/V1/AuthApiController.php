<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Resources\UserResource;
use App\Services\AuthService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AuthApiController extends Controller
{
    protected AuthService $authService;

    public function __construct(AuthService $authService)
    {
        $this->authService = $authService;
    }

    /**
     * Handle login request.
     */
    public function login(LoginRequest $request): JsonResponse
    {
        $validated = $request->validated();

        // Attempt authentication
        $user = $this->authService->attemptLogin(
            $validated['email'],
            $validated['password']
        );

        if (! $user) {
            return ApiResponse::error('Kredensial tidak valid', [], 401);
        }

        // Create token (masa berlaku tetap menurut role, lihat AuthService::buatToken)
        $sesi = $this->authService->buatToken($user);

        // Return token, waktu kedaluwarsa, dan data user
        return ApiResponse::success([
            'token' => $sesi['token'],
            'expires_at' => $sesi['expires_at']->toIso8601String(),
            'user' => new UserResource($user),
        ], [], 200);
    }

    /**
     * Handle logout request.
     */
    public function logout(Request $request): JsonResponse
    {
        $user = $request->user();

        // Revoke current token
        $this->authService->revokeToken($user);

        return ApiResponse::success([
            'message' => 'Logout berhasil',
        ], [], 200);
    }

    /**
     * Get authenticated user data.
     */
    public function me(Request $request): JsonResponse
    {
        $user = $request->user();

        return ApiResponse::success(new UserResource($user), [], 200);
    }
}
