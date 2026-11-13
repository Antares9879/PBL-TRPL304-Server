<?php

namespace App\Support;

/**
 * Aturan murni Modul 8 (tanpa database/Laravel, bisa diuji unit).
 * Nilai enum dipakai dalam bentuk string ('admin', 'aktif', dst.).
 */
final class AturanUser
{
    /** ASUMSI TIM: bcrypt memotong input di 72 BYTE (bukan karakter). */
    public const MAKS_PASSWORD_BYTE = 72;

    public static function normalisasiEmail(string $email): string
    {
        return mb_strtolower(trim($email));
    }

    public static function passwordTerlaluPanjang(string $password): bool
    {
        return strlen($password) > self::MAKS_PASSWORD_BYTE;
    }

    /** Escape wildcard LIKE (karakter escape bawaan MySQL = backslash). */
    public static function escapeLike(string $teks): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $teks);
    }

    /**
     * Hanya kolom yang ADA di $sesudah dan nilainya berbeda (perbandingan ketat).
     *
     * @param  array<string,mixed>  $sebelum
     * @param  array<string,mixed>  $sesudah
     * @return array<string,array{0:mixed,1:mixed}> kolom => [lama, baru]
     */
    public static function selisih(array $sebelum, array $sesudah): array
    {
        $hasil = [];
        foreach ($sesudah as $kolom => $baru) {
            if (array_key_exists($kolom, $sebelum) && $sebelum[$kolom] !== $baru) {
                $hasil[$kolom] = [$sebelum[$kolom], $baru];
            }
        }

        return $hasil;
    }

    public static function adminAktif(string $role, string $status): bool
    {
        return $role === 'admin' && $status === 'aktif';
    }

    /**
     * @param  array{role:string,status:string}  $sebelum
     * @param  array{role:string,status:string}  $sesudah
     */
    public static function mengurangiAdminAktif(array $sebelum, array $sesudah): bool
    {
        return self::adminAktif($sebelum['role'], $sebelum['status'])
            && ! self::adminAktif($sesudah['role'], $sesudah['status']);
    }

    /**
     * Larangan admin atas akunnya sendiri (kebijakan UX; invarian keselamatan ada di mengurangiAdminAktif).
     *
     * @param  array{role:string,status:string}  $sebelum
     * @param  array{role:string,status:string}  $sesudah
     * @return array<string,string> kolom => pesan
     */
    public static function galatDiriSendiri(array $sebelum, array $sesudah): array
    {
        $galat = [];
        if ($sebelum['status'] === 'aktif' && $sesudah['status'] !== 'aktif') {
            $galat['status'] = 'Anda tidak dapat menonaktifkan akun Anda sendiri.';
        }
        if ($sebelum['role'] === 'admin' && $sesudah['role'] !== 'admin') {
            $galat['role'] = 'Anda tidak dapat menurunkan role akun Anda sendiri.';
        }

        return $galat;
    }

    /**
     * Aksi audit untuk satu perubahan (satu baris audit per aksi).
     *
     * @param  array<string,array{0:mixed,1:mixed}>  $selisih
     * @return list<string> subset dari update | ubah_role | activate | deactivate
     */
    public static function aksiAudit(array $selisih): array
    {
        $aksi = [];
        if (array_diff(array_keys($selisih), ['role', 'status']) !== []) {
            $aksi[] = 'update';
        }
        if (isset($selisih['role'])) {
            $aksi[] = 'ubah_role';
        }
        if (isset($selisih['status'])) {
            $aksi[] = $selisih['status'][1] === 'aktif' ? 'activate' : 'deactivate';
        }

        return $aksi;
    }
}
