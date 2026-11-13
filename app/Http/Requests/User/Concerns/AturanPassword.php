<?php

namespace App\Http\Requests\User\Concerns;

use App\Support\AturanUser;
use Closure;
use Illuminate\Validation\Rules\Password;

/** Kebijakan password (ASUMSI TIM): min. 8 karakter, ada huruf dan angka, maks. 72 BYTE (batas bcrypt). */
trait AturanPassword
{
    /** @return array<int, mixed> */
    protected function aturanPasswordBaru(): array
    {
        return [
            'required',
            'string',
            Password::min(8)->letters()->numbers(),
            static function (string $atribut, mixed $nilai, Closure $gagal): void {
                if (is_string($nilai) && AturanUser::passwordTerlaluPanjang($nilai)) {
                    $gagal('Password terlalu panjang (maksimum 72 byte).');
                }
            },
        ];
    }
}
