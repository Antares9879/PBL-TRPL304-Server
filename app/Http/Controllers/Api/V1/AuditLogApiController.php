<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\AuditLog\IndexAuditLogRequest;
use App\Http\Resources\AuditLogResource;
use App\Models\AuditLog;
use App\Services\AuditLogService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/** Modul 16. Read-only, admin saja (middleware role:admin + AuditLogPolicy::viewAny). Tidak ada jalur tulis. */
class AuditLogApiController extends Controller
{
    public function __construct(private readonly AuditLogService $service) {}

    public function index(IndexAuditLogRequest $request): JsonResponse
    {
        Gate::authorize('viewAny', AuditLog::class);

        ['dari' => $dari, 'sampai' => $sampai] = $request->rentang();
        $halaman = $this->service->daftar($request->filter(), $dari, $sampai, $request->limit());

        return ApiResponse::success(AuditLogResource::collection($halaman->items()), [
            'next_cursor' => $halaman->nextCursor()?->encode(),
            'has_more' => $halaman->hasMorePages(),
            'tanggal_dari' => $dari->format('Y-m-d'),
            'tanggal_sampai' => $sampai->format('Y-m-d'),
        ]);
    }
}
