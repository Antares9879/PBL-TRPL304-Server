<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Perkawinan\IndexPerkawinanRequest;
use App\Http\Requests\Perkawinan\LaporkanKelahiranRequest;
use App\Http\Requests\Perkawinan\StorePerkawinanRequest;
use App\Http\Resources\PerkawinanResource;
use App\Models\RiwayatPerkawinan;
use App\Services\PerkawinanService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

/** Modul 4. Controller tipis: validasi → PerkawinanService → ApiResponse. Tidak ada update/delete (riwayat tak bisa dihapus). */
class PerkawinanApiController extends Controller
{
    public function __construct(private readonly PerkawinanService $service) {}

    public function index(IndexPerkawinanRequest $request): JsonResponse
    {
        $paginator = $this->service->daftar($request->filter(), $request->limit());

        return ApiResponse::paginated($paginator, PerkawinanResource::class);
    }

    public function store(StorePerkawinanRequest $request): JsonResponse
    {
        $riwayat = $this->service->store($request->validated(), $request->user());

        return ApiResponse::success(new PerkawinanResource($riwayat), [], 201);
    }

    public function laporkanKelahiran(LaporkanKelahiranRequest $request, RiwayatPerkawinan $perkawinan): JsonResponse
    {
        $anak = $this->service->laporkanKelahiran($perkawinan, $request->validated(), $request->user());

        return ApiResponse::success(['anak_tercatat' => $anak], [], 201);
    }
}
