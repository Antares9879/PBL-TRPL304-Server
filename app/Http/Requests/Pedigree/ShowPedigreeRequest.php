<?php

namespace App\Http\Requests\Pedigree;

use App\Enums\ArahPedigree;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ShowPedigreeRequest extends FormRequest
{
    public const KEDALAMAN_DEFAULT = 4;

    public function authorize(): bool
    {
        return true; // pembatasan role: middleware role: + DombaPolicy::view di controller
    }

    public function rules(): array
    {
        return [
            'arah' => ['nullable', Rule::enum(ArahPedigree::class)],
            // Bagian dari pertahanan SQL injection + batas biaya CTE: integer ketat 1–6
            'kedalaman' => ['nullable', 'integer', 'between:1,6'],
        ];
    }

    public function arah(): ArahPedigree
    {
        return ArahPedigree::tryFrom((string) $this->validated('arah')) ?? ArahPedigree::Leluhur;
    }

    public function kedalaman(): int
    {
        return (int) ($this->validated('kedalaman') ?? self::KEDALAMAN_DEFAULT);
    }
}
