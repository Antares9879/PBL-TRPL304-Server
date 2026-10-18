<?php

namespace App\Http\Requests\Domba;

use App\Enums\JenisKelamin;
use App\Enums\StatusDomba;
use Illuminate\Foundation\Http\Attributes\FailOnUnknownFields;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

#[FailOnUnknownFields]
class UpdateDombaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Middleware handles role
    }

    public function rules(): array
    {
        return [
            'tag_id' => ['sometimes', 'string', 'max:100', Rule::unique('domba', 'tag_id')->ignore($this->route('id'))],
            'nama' => ['nullable', 'string', 'max:100'],
            'jenis_kelamin' => ['sometimes', Rule::enum(JenisKelamin::class)],
            'tanggal_lahir' => ['nullable', 'date'],
            'ras' => ['nullable', 'string', 'max:100'],
            'kandang' => ['nullable', 'string', 'max:100'],
            'status' => ['sometimes', Rule::enum(StatusDomba::class)],
            'sire_id' => ['nullable', 'exists:domba,id'],
            'dam_id' => ['nullable', 'exists:domba,id'],
        ];
    }
}
