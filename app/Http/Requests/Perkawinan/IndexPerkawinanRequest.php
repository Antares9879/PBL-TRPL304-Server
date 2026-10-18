<?php

namespace App\Http\Requests\Perkawinan;

use Illuminate\Foundation\Http\FormRequest;

class IndexPerkawinanRequest extends FormRequest
{
    public const LIMIT_DEFAULT = 20;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'sire_id' => ['nullable', 'integer', 'min:1'],
            'dam_id' => ['nullable', 'integer', 'min:1'],
            // Rule `boolean` Laravel menolak "true"/"false" di query string; daftar eksplisit ini menerimanya.
            'sudah_melahirkan' => ['nullable', 'in:0,1,true,false'],
            'cursor' => ['nullable', 'string', 'max:500'],
            'limit' => ['nullable', 'integer', 'between:1,100'],
        ];
    }

    /** @return array{sire_id?:int, dam_id?:int, sudah_melahirkan?:bool} */
    public function filter(): array
    {
        $filter = [];
        if ($this->filled('sire_id')) {
            $filter['sire_id'] = (int) $this->input('sire_id');
        }
        if ($this->filled('dam_id')) {
            $filter['dam_id'] = (int) $this->input('dam_id');
        }
        if ($this->filled('sudah_melahirkan')) {
            $filter['sudah_melahirkan'] = filter_var($this->input('sudah_melahirkan'), FILTER_VALIDATE_BOOLEAN);
        }

        return $filter;
    }

    public function limit(): int
    {
        return $this->filled('limit') ? (int) $this->input('limit') : self::LIMIT_DEFAULT;
    }
}
