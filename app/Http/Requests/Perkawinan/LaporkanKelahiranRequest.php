<?php

namespace App\Http\Requests\Perkawinan;

use App\Enums\JenisKelamin;
use App\Enums\KondisiAnak;
use App\Enums\KondisiInduk;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Atribut anak selain yang tercantum di bawah (sire_id, dam_id, status, status_verifikasi, sumber_entri,
 * riwayat_perkawinan_id, dicatat_oleh, dilaporkan_oleh) TIDAK diterima dari request: diatur di PerkawinanService.
 * Sengaja TANPA rule `unique:domba,tag_id`: keunikan diputuskan constraint DB di dalam transaksi (409 + rollback).
 */
class LaporkanKelahiranRequest extends FormRequest
{
    /** ASUMSI TIM: batas wajar agar array tak terbatas tidak menjadi vektor beban. */
    public const MAKS_ANAK = 8;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'tanggal_kelahiran' => ['required', 'date_format:Y-m-d', 'before_or_equal:tomorrow'],
            'kondisi_induk' => ['required', Rule::enum(KondisiInduk::class)],
            'anak' => ['required', 'array', 'min:1', 'max:'.self::MAKS_ANAK],
            'anak.*.jenis_kelamin' => ['required', Rule::enum(JenisKelamin::class)],
            'anak.*.kondisi' => ['required', Rule::enum(KondisiAnak::class)],
            // ASUMSI TIM: bobot lahir wajar 0,5–10 kg; kolom performa_domba.berat DECIMAL(6,2)
            'anak.*.bobot_lahir' => ['nullable', 'numeric', 'decimal:0,2', 'between:0.5,10'],
            // kolom domba.tag_id VARCHAR(50); collation tak peka huruf besar/kecil → distinct:ignore_case
            'anak.*.tag_id' => ['nullable', 'string', 'max:50', 'distinct:ignore_case'],
        ];
    }

    /** Anak mati tidak diberi tag_id (tidak akan pernah diverifikasi/ditandai). */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                foreach ((array) $this->input('anak', []) as $i => $anak) {
                    if (is_array($anak) && ($anak['kondisi'] ?? null) === KondisiAnak::Mati->value && ($anak['tag_id'] ?? null) !== null) {
                        $validator->errors()->add("anak.{$i}.tag_id", 'Anak yang lahir mati tidak boleh diberi tag_id.');
                    }
                }
            },
        ];
    }

    public function messages(): array
    {
        return [
            'kondisi_induk.required' => 'Field wajib diisi: kondisi_induk',
        ];
    }
}
