<?php

namespace App\Http\Requests\Performa;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexPerformaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Aturan cursor & limit ditulis langsung di sini. Bila trait Concerns/CursorPaginationRules milik tim
     * sudah ada, ganti dua baris terakhir dengan pemanggilannya (nama method-nya tidak saya ketahui).
     */
    public function rules(): array
    {
        return [
            'domba_id' => ['required', 'integer', Rule::exists('domba', 'id')],
            'cursor' => ['nullable', 'string'],
            'limit' => ['nullable', 'integer', 'between:1,100'],
        ];
    }
}
