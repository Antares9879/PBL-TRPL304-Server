<?php

namespace App\Support;

use Illuminate\Http\JsonResponse;
use Illuminate\Pagination\CursorPaginator;

class ApiResponse
{
    /**
     * Return a success response.
     *
     * @param  mixed  $data
     */
    public static function success($data = null, array $meta = [], int $status = 200): JsonResponse
    {
        $response = ['success' => true];

        if ($data !== null) {
            $response['data'] = $data;
        }

        if (! empty($meta)) {
            $response['meta'] = $meta;
        }

        return response()->json($response, $status);
    }

    /**
     * Return an error response.
     */
    public static function error(string $message, array $errors = [], int $status = 400): JsonResponse
    {
        $response = [
            'success' => false,
            'message' => $message,
        ];

        if (! empty($errors)) {
            $response['errors'] = $errors;
        }

        return response()->json($response, $status);
    }

    /**
     * Return a paginated response with cursor pagination.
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
