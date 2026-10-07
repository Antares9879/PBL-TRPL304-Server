<?php

namespace App\Support;

use Illuminate\Http\JsonResponse;
use Illuminate\Pagination\CursorPaginator;
use Illuminate\Http\Resources\Json\JsonResource;

class ApiResponse
{
    /**
     * Return a success response.
     *
     * @param mixed $data
     * @param array $meta
     * @param int $status
     * @return JsonResponse
     */
    public static function success($data = null, array $meta = [], int $status = 200): JsonResponse
    {
        $response = ['success' => true];

        if ($data !== null) {
            $response['data'] = $data;
        }

        if (!empty($meta)) {
            $response['meta'] = $meta;
        }

        return response()->json($response, $status);
    }

    /**
     * Return an error response.
     *
     * @param string $message
     * @param array $errors
     * @param int $status
     * @return JsonResponse
     */
    public static function error(string $message, array $errors = [], int $status = 400): JsonResponse
    {
        $response = [
            'success' => false,
            'message' => $message,
        ];

        if (!empty($errors)) {
            $response['errors'] = $errors;
        }

        return response()->json($response, $status);
    }

    /**
     * Return a paginated response with cursor pagination.
     *
     * @param CursorPaginator $paginator
     * @param string $resourceClass
     * @return JsonResponse
     */
    public static function paginated(CursorPaginator $paginator, string $resourceClass): JsonResponse
    {
        $data = $resourceClass::collection($paginator->items());

        $meta = [
            'next_cursor' => $paginator->nextCursor()?->encode(),
            'has_more' => $paginator->hasMorePages(),
        ];

        return self::success($data, $meta);
    }
}
