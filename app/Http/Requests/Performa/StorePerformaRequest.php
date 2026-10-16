<?php

namespace App\Http\Requests\Performa;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * POST /performa — dipanggil sync queue aplikasi mobile (offline-first).
 * `dicatat_oleh` SENGAJA tidak diterima dari payload; selalu user terautentikasi.
 */
class StorePerformaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // pembatasan role sudah di middleware; semua role boleh mencatat
    }

    /** UUID dinormalkan ke huruf kecil agar "ABC…" dan "abc…" dianggap entri yang sama. */
    protected function prepareForValidation(): void
    {
        $uuid = $this->input('client_uuid');

        if (is_string($uuid)) {
            $this->merge(['client_uuid' => strtolower(trim($uuid))]);
        }
    }

    public function rules(): array
    {
        return [
            'client_uuid' => ['required', 'uuid'],
            'domba_id' => ['required', 'integer', Rule::exists('domba', 'id')],

            // before_or_equal:tomorrow = toleransi zona waktu: klien WIB (UTC+7) yang mencatat setelah
            // tengah malam lokal punya tanggal "besok" menurut server berzona UTC. Tanpa toleransi,
            // entri sah dari antrean offline ditolak.
            'tanggal_catat' => ['required', 'date_format:Y-m-d', 'before_or_equal:tomorrow'],

            // Batas berat = ASUMSI (bobot lahir ±1–6 kg, pejantan dewasa besar bisa >100 kg). Sesuaikan bila klien punya data lain.
            'berat' => ['nullable', 'numeric', 'decimal:0,2', 'between:0.5,200', 'required_without_all:bcs_score,catatan_kesehatan'],
            'bcs_score' => ['nullable', 'numeric', 'decimal:0,1', 'between:1,5'],
            'catatan_kesehatan' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function messages(): array
    {
        return [
            'berat.required_without_all' => 'Isi minimal salah satu: berat, bcs_score, atau catatan_kesehatan.',
        ];
    }
}
