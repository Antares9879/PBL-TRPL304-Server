<?php

namespace App\Exceptions;

use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

/** Laporan kelahiran kedua pada riwayat yang sama → 409. Merender dirinya sendiri (tanpa entri di bootstrap/app.php). */
class KelahiranSudahDilaporkanException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('Kelahiran sudah dilaporkan');
    }

    /** Kejadian normal (retry/konkuren), bukan error aplikasi: jangan memenuhi log. */
    public function report(): bool
    {
        return false;
    }

    public function render(Request $request): JsonResponse
    {
        return ApiResponse::error($this->getMessage(), [], 409);
    }
}
