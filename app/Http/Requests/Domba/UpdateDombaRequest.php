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
            'is_foundation_stock' => ['sometimes', 'boolean'],
            'sire_id' => [
                'nullable',
                Rule::exists('domba', 'id')->where('jenis_kelamin', JenisKelamin::Jantan->value),
                Rule::notIn([$this->route('id')]),
            ],
            'dam_id' => [
                'nullable',
                Rule::exists('domba', 'id')->where('jenis_kelamin', JenisKelamin::Betina->value),
                Rule::notIn([$this->route('id')]),
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'sire_id.exists' => 'sire_id harus individu berjenis kelamin jantan yang terdaftar.',
            'sire_id.not_in' => 'sire_id tidak boleh merujuk ke domba itu sendiri.',
            'dam_id.exists' => 'dam_id harus individu berjenis kelamin betina yang terdaftar.',
            'dam_id.not_in' => 'dam_id tidak boleh merujuk ke domba itu sendiri.',
        ];
    }
}
