<?php

namespace App\Http\Requests\Domba;

use App\Support\DombaImportSchema;
use Illuminate\Foundation\Http\FormRequest;

class ImportDombaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'file' => [
                'required',
                'file',
                'extensions:xlsx,csv',
                'max:'.DombaImportSchema::MAKS_UKURAN_KB,
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'file.required' => 'File import wajib diunggah.',
            'file.file' => 'File import tidak valid.',
            'file.extensions' => 'Format file harus .xlsx atau .csv.',
            'file.max' => 'Ukuran file maksimal 10 MB.',
        ];
    }
}
