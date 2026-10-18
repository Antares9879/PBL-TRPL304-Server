<?php

namespace App\Support;

use App\Enums\KondisiAnak;
use App\Enums\StatusDomba;
use App\Enums\StatusVerifikasi;

/**
 * Aturan murni Modul 4 (tanpa database/Laravel, bisa diuji unit).
 * Semua tanggal berformat Y-m-d sehingga perbandingan string = perbandingan kronologis.
 */
final class AturanPerkawinan
{
    /** ASUMSI TIM: label ras untuk anak dari tetua berbeda ras (selaras PedigreeGenerator). */
    public const RAS_PERSILANGAN = 'Cross';

    /**
     * Sama & terisi → ras itu; keduanya terisi tapi beda → Cross; salah satu/keduanya kosong → NULL
     * (ras tidak diketahui BUKAN berarti persilangan).
     */
    public static function rasAnak(?string $rasSire, ?string $rasDam): ?string
    {
        $sire = self::bersih($rasSire);
        $dam = self::bersih($rasDam);

        if ($sire === null || $dam === null) {
            return null;
        }

        return mb_strtolower($sire) === mb_strtolower($dam) ? $sire : self::RAS_PERSILANGAN;
    }

    /** Anak mati dicatat (dasar jumlah_anak_per_kelahiran, Modul 7) tetapi tidak masuk populasi aktif. */
    public static function statusAnak(KondisiAnak $kondisi): StatusDomba
    {
        return $kondisi === KondisiAnak::Mati ? StatusDomba::NonAktif : StatusDomba::Aktif;
    }

    /** Keputusan tim: anak mati tidak perlu diverifikasi admin (mencegah antrean pending berisi bangkai). */
    public static function verifikasiAnak(KondisiAnak $kondisi): StatusVerifikasi
    {
        return $kondisi === KondisiAnak::Mati ? StatusVerifikasi::Terverifikasi : StatusVerifikasi::Pending;
    }

    /**
     * @return array<string,string> kolom => pesan; tanggal_kawin tidak boleh sebelum tanggal lahir tetua (bila diketahui)
     */
    public static function tanggalKawinError(string $tanggalKawin, ?string $lahirSire, ?string $lahirDam): array
    {
        $galat = [];
        if ($lahirSire !== null && $tanggalKawin < $lahirSire) {
            $galat['sire_id'] = 'tanggal_kawin tidak boleh sebelum tanggal lahir pejantan.';
        }
        if ($lahirDam !== null && $tanggalKawin < $lahirDam) {
            $galat['dam_id'] = 'tanggal_kawin tidak boleh sebelum tanggal lahir induk.';
        }

        return $galat;
    }

    /** Tanpa jendela masa bunting (belum disetujui sebagai penolakan keras); hanya urutan kronologis. */
    public static function tanggalKelahiranError(string $tanggalKawin, string $tanggalKelahiran): ?string
    {
        return $tanggalKelahiran < $tanggalKawin ? 'tanggal_kelahiran tidak boleh sebelum tanggal_kawin.' : null;
    }

    /**
     * Indeks (dalam daftar anak) yang tag_id-nya bentrok. Perbandingan tak peka huruf besar/kecil
     * (collation utf8mb4_unicode_ci). Anak tanpa tag_id (NULL) tidak pernah bentrok.
     *
     * @param  list<?string>  $tagAnak
     * @param  list<string>  $tagBentrok
     * @return list<int>
     */
    public static function indeksTagBentrok(array $tagAnak, array $tagBentrok): array
    {
        $set = [];
        foreach ($tagBentrok as $tag) {
            $set[mb_strtolower((string) $tag)] = true;
        }

        $hasil = [];
        foreach (array_values($tagAnak) as $i => $tag) {
            if ($tag !== null && isset($set[mb_strtolower((string) $tag)])) {
                $hasil[] = $i;
            }
        }

        return $hasil;
    }

    private static function bersih(?string $nilai): ?string
    {
        $nilai = $nilai === null ? null : trim($nilai);

        return $nilai === '' ? null : $nilai;
    }
}
