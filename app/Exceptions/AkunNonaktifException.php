<?php

namespace App\Exceptions;

use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

/** Login dengan password benar pada akun non_aktif → 403. Merender dirinya sendiri. */
class AkunNonaktifException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('Akun dinonaktifkan');
    }

    public function report(): bool
    {
        return false;
    }

    public function render(Request $request): JsonResponse
    {
        return ApiResponse::error($this->getMessage(), [], 403);
    }
}
