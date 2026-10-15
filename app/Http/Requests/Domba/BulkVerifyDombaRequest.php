<?php

namespace App\Http\Requests\Domba;

use Illuminate\Foundation\Http\FormRequest;

class BulkVerifyDombaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer'],
        ];
    }
}
