<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StorePerformaRequest;
use App\Http\Resources\Api\V1\PerformaResource;
use App\Models\PerformaDomba;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PerformaController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = PerformaDomba::query();

        if ($request->filled('domba_id')) {
            $query->where('domba_id', $request->domba_id);
        }

        $query->orderBy('id', 'asc');

        $limit = $request->integer('limit', 20);
        $limit = min($limit, 100);

        $performas = $query->cursorPaginate($limit);

        return ApiResponse::paginated($performas, PerformaResource::class);
    }

    public function store(StorePerformaRequest $request): JsonResponse
    {
        $validated = $request->validated();

        // Idempotency check
        if (isset($validated['client_uuid'])) {
            $existing = PerformaDomba::where('client_uuid', $validated['client_uuid'])->first();
            if ($existing) {
                return ApiResponse::success(new PerformaResource($existing), [], 200);
            }
        }

        $performa = new PerformaDomba($validated);
        $performa->dicatat_oleh = $request->user()->id;
        $performa->save();

        return ApiResponse::success(new PerformaResource($performa), [], 201);
    }
}
