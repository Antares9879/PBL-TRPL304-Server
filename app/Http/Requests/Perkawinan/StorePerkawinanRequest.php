<?php

namespace App\Http\Requests\Perkawinan;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePerkawinanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // pembatasan role sudah di middleware `role:`
    }

    /**
     * Jenis kelamin, status verifikasi/non_aktif, dan urutan tanggal terhadap tetua diperiksa di
     * PerkawinanService (butuh baris domba). `dilaporkan_oleh`/`tanggal_kelahiran`/`kondisi_induk`
     * tidak diterima di sini sama sekali.
     */
    public function rules(): array
    {
        return [
            'sire_id' => ['required', 'integer', 'min:1', Rule::exists('domba', 'id')],
            'dam_id' => ['required', 'integer', 'min:1', Rule::exists('domba', 'id')],
            // before_or_equal:tomorrow = toleransi zona waktu klien WIB vs server UTC (sama dengan StorePerformaRequest)
            'tanggal_kawin' => ['required', 'date_format:Y-m-d', 'before_or_equal:tomorrow'],
            'blok_kandang' => ['nullable', 'string', 'max:100'],
        ];
    }
}
