<?php

namespace App\Exceptions;

use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

/** POST /perkawinan identik (sire, dam, tanggal_kawin sama) → 409 (hampir pasti kirim ganda). */
class PerkawinanSudahAdaException extends RuntimeException
{
    public function __construct(public readonly int $perkawinanId)
    {
        parent::__construct('Perkawinan yang sama sudah tercatat');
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
