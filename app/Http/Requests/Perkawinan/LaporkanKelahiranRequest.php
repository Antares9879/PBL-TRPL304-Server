<?php

namespace App\Http\Requests\Perkawinan;

use App\Enums\JenisKelamin;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class LaporkanKelahiranRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'tanggal_kelahiran' => ['required', 'date'],
            'kondisi_induk' => ['nullable', 'string', 'max:100'],
            'anak' => ['required', 'array', 'min:1'],
            'anak.*.jenis_kelamin' => ['required', Rule::enum(JenisKelamin::class)],
            'anak.*.kondisi' => ['required', 'in:hidup,mati'],
            'anak.*.bobot_lahir' => ['nullable', 'numeric', 'min:0'],
        ];
    }
}
