<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Pedigree\ShowPedigreeRequest;
use App\Http\Resources\PedigreeNodeResource;
use App\Models\Domba;
use App\Services\PedigreeService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class PedigreeApiController extends Controller
{
    public function show(ShowPedigreeRequest $request, Domba $domba, PedigreeService $service): JsonResponse
    {
        Gate::authorize('view', $domba);

        $hasil = $service->susun($domba->getKey(), $request->arah(), $request->kedalaman());

        return ApiResponse::success(new PedigreeNodeResource($hasil['pohon']), $hasil['meta']);
    }
}
