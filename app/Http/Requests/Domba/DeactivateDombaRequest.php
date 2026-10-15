<?php

namespace App\Http\Requests\Domba;

use Illuminate\Foundation\Http\FormRequest;

class DeactivateDombaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'alasan' => ['nullable', 'string', 'max:255'],
        ];
    }
}
