<?php

namespace App\Http\Requests\Pedigree;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class ShowPedigreeRequest extends FormRequest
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
            'arah' => ['nullable', 'in:leluhur,keturunan'],
            'kedalaman' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
