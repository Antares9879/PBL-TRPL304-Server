<?php

namespace App\Exceptions;

use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * File import tidak valid (format, ukuran, sheet, header, atau jumlah baris) → 422.
 */
class ImportFileInvalidException extends RuntimeException
{
    /**
     * @param  list<string>  $errors
     */
    public function __construct(
        public readonly array $errors,
        string $message = 'File import tidak valid'
    ) {
        parent::__construct($message);
    }

    public function report(): bool
    {
        return false;
    }

    public function render(Request $request): JsonResponse
    {
        return ApiResponse::error($this->getMessage(), ['file' => $this->errors], 422);
    }
}
