<?php

namespace App\Exceptions;

use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

/** Perubahan akan meninggalkan nol admin aktif → 409. Hanya terjangkau lewat balapan antar-admin. */
class AdminTerakhirException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('Harus tersisa minimal satu admin aktif');
    }

    public function report(): bool
    {
        return false;
    }

    public function render(Request $request): JsonResponse
    {
        return ApiResponse::error($this->getMessage(), [], 409);
    }
}
