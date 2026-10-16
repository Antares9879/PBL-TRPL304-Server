<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Performa\IndexPerformaRequest;
use App\Http\Requests\Performa\StorePerformaRequest;
use App\Http\Resources\PerformaResource;
use App\Services\PerformaService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

/**
 * Modul 3. Sengaja HANYA index & store: tabel append-only, koreksi = entri baru (tidak ada update/delete).
 */
class PerformaApiController extends Controller
{
    public function __construct(private readonly PerformaService $service) {}

    public function index(IndexPerformaRequest $request): JsonResponse
    {
        $paginator = $this->service->riwayat(
            dombaId: $request->integer('domba_id'),
            limit: $request->integer('limit', 20),
        );

        return ApiResponse::paginated($paginator, PerformaResource::class);
    }

    public function store(StorePerformaRequest $request): JsonResponse
    {
        $hasil = $this->service->store($request->validated(), $request->user());

        // 201 = entri baru; 200 = pengiriman ulang (idempoten) yang sudah pernah diterima
        return ApiResponse::success(new PerformaResource($hasil['performa']), [], $hasil['baru'] ? 201 : 200);
    }
}
