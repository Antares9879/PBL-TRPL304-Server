<?php

namespace App\Http\Requests\Performa;

use Illuminate\Foundation\Http\FormRequest;

class StorePerformaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'client_uuid' => ['required', 'string', 'max:36'], // idempotency key
            'domba_id' => ['required', 'integer', 'exists:domba,id'],
            'tanggal_catat' => ['required', 'date'],
            'berat' => ['required', 'numeric', 'min:0'],
            'bcs_score' => ['nullable', 'numeric', 'min:1', 'max:5'],
            'catatan_kesehatan' => ['nullable', 'string'],
        ];
    }
}
