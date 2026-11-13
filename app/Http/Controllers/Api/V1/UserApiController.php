<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\User\IndexUserRequest;
use App\Http\Requests\User\ResetPasswordRequest;
use App\Http\Requests\User\StoreUserRequest;
use App\Http\Requests\User\UpdateUserRequest;
use App\Http\Resources\UserManajemenResource;
use App\Models\User;
use App\Services\UserService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

/** Modul 8 (admin saja, dijaga middleware role:admin). Controller tipis. Tidak ada DELETE: akun hanya dinonaktifkan. */
class UserApiController extends Controller
{
    public function __construct(private readonly UserService $service) {}

    public function index(IndexUserRequest $request): JsonResponse
    {
        return ApiResponse::paginated(
            $this->service->daftar($request->filter(), $request->limit()),
            UserManajemenResource::class,
        );
    }

    public function store(StoreUserRequest $request): JsonResponse
    {
        $user = $this->service->store($request->validated(), $request->user());
        $this->service->lampirkanEntri([$user]);

        return ApiResponse::success(new UserManajemenResource($user), [], 201);
    }

    public function update(UpdateUserRequest $request, User $user): JsonResponse
    {
        $diubah = $this->service->ubah($user, $request->perubahan(), $request->user());
        $this->service->lampirkanEntri([$diubah]);

        return ApiResponse::success(new UserManajemenResource($diubah));
    }

    public function resetPassword(ResetPasswordRequest $request, User $user): JsonResponse
    {
        $this->service->aturUlangPassword($user, $request->validated('password'), $request->user());

        return ApiResponse::success(['message' => 'Password berhasil diatur ulang']);
    }
}
