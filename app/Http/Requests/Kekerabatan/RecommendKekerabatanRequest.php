<?php

namespace App\Http\Requests\Kekerabatan;

use App\Enums\ModeRekomendasi;
use App\Enums\ProfilBobot;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RecommendKekerabatanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'mode' => ['nullable', Rule::enum(ModeRekomendasi::class)],
            'profil' => ['nullable', Rule::enum(ProfilBobot::class)],
            'cursor' => ['nullable', 'string', 'max:500'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:'.config('kekerabatan.rekomendasi.limit_maks')],
        ];
    }

    /** Default Mode 2 (kekerabatan), sesuai kontrak: Mode 3 hanya bila ?mode=gabungan. */
    public function mode(): ModeRekomendasi
    {
        return $this->filled('mode') ? ModeRekomendasi::from($this->input('mode')) : ModeRekomendasi::Kekerabatan;
    }

    /** Default `seimbang`; diabaikan pada Mode 2. */
    public function profil(): ProfilBobot
    {
        return $this->filled('profil') ? ProfilBobot::from($this->input('profil')) : ProfilBobot::Seimbang;
    }

    public function limit(): int
    {
        return $this->filled('limit') ? (int) $this->input('limit') : (int) config('kekerabatan.rekomendasi.limit_default');
    }
}
