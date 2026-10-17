<?php

namespace App\Http\Requests\Kekerabatan;

use Illuminate\Foundation\Http\FormRequest;

class CheckKekerabatanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // pembatasan role sudah di middleware `role:`
    }

    public function rules(): array
    {
        return [
            'domba_a' => ['required', 'integer', 'min:1', 'exists:domba,id'],
            'domba_b' => ['required', 'integer', 'min:1', 'exists:domba,id', 'different:domba_a'],
        ];
    }
}
