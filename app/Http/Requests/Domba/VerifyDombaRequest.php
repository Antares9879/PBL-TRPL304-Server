<?php

namespace App\Http\Requests\Domba;

use App\Enums\JenisKelamin;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class VerifyDombaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'tag_id' => ['sometimes', 'string', 'max:100'], // unique checked in controller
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
            'is_foundation_stock' => ['nullable', 'boolean'],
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
