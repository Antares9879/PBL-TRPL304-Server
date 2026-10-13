<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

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
            'sire_id' => ['nullable', 'exists:domba,id'],
            'dam_id' => ['nullable', 'exists:domba,id'],
            'is_foundation_stock' => ['nullable', 'boolean'],
        ];
    }
}
