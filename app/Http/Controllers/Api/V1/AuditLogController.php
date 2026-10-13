<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AuditLogController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = AuditLog::query();

        if ($request->filled('entity_type')) {
            $query->where('entity_type', $request->entity_type);
        }
        if ($request->filled('entity_id')) {
            $query->where('entity_id', $request->entity_id);
        }

        $query->orderBy('created_at', 'desc')->orderBy('id', 'desc');

        $limit = $request->integer('limit', 50);
        $limit = min($limit, 200);

        $logs = $query->cursorPaginate($limit);

        $data = $logs->map(function ($log) {
            return [
                'id' => $log->id,
                'user_id' => $log->user_id,
                'action' => $log->action,
                'entity_type' => $log->entity_type,
                'entity_id' => $log->entity_id,
                'old_values' => $log->old_values,
                'new_values' => $log->new_values,
                'created_at' => $log->created_at?->toIso8601String(),
            ];
        });

        $meta = [
            'next_cursor' => $logs->nextCursor()?->encode(),
            'has_more' => $logs->hasMorePages(),
        ];

        return ApiResponse::success($data, $meta);
    }
}
