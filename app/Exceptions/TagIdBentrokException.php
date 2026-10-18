<?php

namespace App\Exceptions;

use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

/** tag_id anak bentrok dengan domba lain (diputuskan constraint unique DB) → 409; seluruh laporan sudah di-rollback. */
class TagIdBentrokException extends RuntimeException
{
    /** @param  array<string, list<string>>  $errors  mis. ['anak.2.tag_id' => ['tag_id sudah digunakan']] */
    public function __construct(public readonly array $errors)
    {
        parent::__construct('tag_id sudah digunakan');
    }

    public function report(): bool
    {
        return false;
    }

    public function render(Request $request): JsonResponse
    {
        return ApiResponse::error($this->getMessage(), $this->errors, 409);
    }
}
