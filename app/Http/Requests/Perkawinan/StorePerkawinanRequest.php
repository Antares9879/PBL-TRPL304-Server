<?php

namespace App\Http\Requests\Perkawinan;

use Illuminate\Foundation\Http\FormRequest;

class StorePerkawinanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'sire_id' => ['required', 'integer', 'exists:domba,id'],
            'dam_id' => ['required', 'integer', 'exists:domba,id'],
            'tanggal_kawin' => ['required', 'date'],
            'blok_kandang' => ['nullable', 'string', 'max:100'],
        ];
    }
}
