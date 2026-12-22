<?php

namespace App\Http\Requests\Domba;

use App\Enums\JenisKelamin;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreDombaRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'tag_id' => ['required', 'string', 'max:100', 'unique:domba,tag_id'],
            'nama' => ['nullable', 'string', 'max:100'],
            'jenis_kelamin' => ['required', Rule::enum(JenisKelamin::class)],
            'tanggal_lahir' => ['nullable', 'date'],
            'ras' => ['nullable', 'string', 'max:100'],
            'kandang' => ['nullable', 'string', 'max:100'],
            'sire_id' => [
                'nullable',
                Rule::exists('domba', 'id')->where('jenis_kelamin', JenisKelamin::Jantan->value),
            ],
            'dam_id' => [
                'nullable',
                Rule::exists('domba', 'id')->where('jenis_kelamin', JenisKelamin::Betina->value),
            ],
            'is_foundation_stock' => ['nullable', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'sire_id.exists' => 'sire_id harus individu berjenis kelamin jantan yang terdaftar.',
            'dam_id.exists' => 'dam_id harus individu berjenis kelamin betina yang terdaftar.',
        ];
    }
}
