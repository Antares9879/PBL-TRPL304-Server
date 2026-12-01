<?php

namespace App\Support;

use DateTimeImmutable;
use DateTimeInterface;

/**
 * Aturan murni validasi dan normalisasi header serta baris impor domba (tanpa Laravel/DB).
 */
final class AturanImportDomba
{
    /**
     * Normalisasi dan validasi baris header spreadsheet.
     *
     * @param  array<int, mixed>  $selHeader
     * @return array{ok: bool, peta: array<string, int>, galat: list<string>}
     */
    public static function validasiHeader(array $selHeader): array
    {
        $kolomDikenal = DombaImportSchema::namaKolom();
        $kolomWajib = DombaImportSchema::kolomWajib();

        $peta = [];
        $galat = [];
        $asing = [];
        $ganda = [];

        foreach ($selHeader as $indeks => $nilai) {
            $teks = self::keString($nilai);
            if ($indeks === 0) {
                $teks = self::hapusBom($teks);
            }
            $nama = mb_strtolower(trim($teks));

            if ($nama === '') {
                continue;
            }

            if (! in_array($nama, $kolomDikenal, true)) {
                $asing[] = $nama;

                continue;
            }

            if (array_key_exists($nama, $peta)) {
                $ganda[] = $nama;

                continue;
            }

            $peta[$nama] = (int) $indeks;
        }

        foreach ($kolomWajib as $wajib) {
            if (! array_key_exists($wajib, $peta)) {
                $galat[] = "Kolom wajib tidak ditemukan: {$wajib}";
            }
        }

        foreach (array_unique($asing) as $kolomAsing) {
            $galat[] = "Kolom tidak dikenal: {$kolomAsing}";
        }

        foreach (array_unique($ganda) as $kolomGanda) {
            $galat[] = "Kolom ganda ditemukan: {$kolomGanda}";
        }

        return [
            'ok' => $galat === [],
            'peta' => $peta,
            'galat' => $galat,
        ];
    }

    /**
     * Cek apakah seluruh sel pada baris kosong (hanya whitespace atau null).
     *
     * @param  array<int, mixed>  $selBaris
     */
    public static function barisKosong(array $selBaris): bool
    {
        foreach ($selBaris as $nilai) {
            if ($nilai instanceof DateTimeInterface) {
                return false;
            }
            if (is_bool($nilai)) {
                return false;
            }
            if (trim(self::keString($nilai)) !== '') {
                return false;
            }
        }

        return true;
    }

    /**
     * Petakan baris mentah ke array asosiatif berdasarkan peta header.
     *
     * @param  array<int, mixed>  $selBaris
     * @param  array<string, int>  $petaHeader
     * @return array<string, mixed>
     */
    public static function petakanBaris(array $selBaris, array $petaHeader): array
    {
        $hasil = [];
        foreach (DombaImportSchema::namaKolom() as $kolom) {
            $hasil[$kolom] = isset($petaHeader[$kolom]) ? ($selBaris[$petaHeader[$kolom]] ?? null) : null;
        }

        return $hasil;
    }

    /**
     * Validasi dan normalisasi satu baris data domba.
     *
     * @param  array<string, mixed>  $baris
     * @return array{
     *     ok: bool,
     *     data: ?array{
     *         tag_id: string,
     *         nama: ?string,
     *         jenis_kelamin: string,
     *         tanggal_lahir: string,
     *         ras: ?string,
     *         kandang: ?string,
     *         status: string,
     *         sire_tag_id: ?string,
     *         dam_tag_id: ?string,
     *         is_foundation_stock: bool
     *     },
     *     tag_id: ?string,
     *     kolom: ?string,
     *     alasan: ?string
     * }
     */
    public static function validasiBaris(array $baris, ?DateTimeImmutable $batasTanggalLahir = null): array
    {
        $tagId = self::normalisasiTeksOpsional($baris['tag_id'] ?? null);
        if ($tagId === null) {
            return self::gagal(null, 'tag_id', 'tag_id wajib diisi');
        }
        if (mb_strlen($tagId) > 50) {
            return self::gagal($tagId, 'tag_id', 'tag_id maksimal 50 karakter');
        }

        $nama = self::normalisasiTeksOpsional($baris['nama'] ?? null);
        if ($nama !== null && mb_strlen($nama) > 100) {
            return self::gagal($tagId, 'nama', 'nama maksimal 100 karakter');
        }

        $jenisKelamin = self::parseJenisKelamin($baris['jenis_kelamin'] ?? null);
        if ($jenisKelamin === null) {
            return self::gagal($tagId, 'jenis_kelamin', 'jenis_kelamin harus jantan atau betina');
        }

        $hasilTanggal = self::parseTanggalLahir($baris['tanggal_lahir'] ?? null, $batasTanggalLahir);
        if (! $hasilTanggal['ok']) {
            return self::gagal($tagId, 'tanggal_lahir', $hasilTanggal['galat'] ?? 'tanggal_lahir tidak valid');
        }

        $ras = self::normalisasiTeksOpsional($baris['ras'] ?? null);
        if ($ras !== null && mb_strlen($ras) > 50) {
            return self::gagal($tagId, 'ras', 'ras maksimal 50 karakter');
        }

        $kandang = self::normalisasiTeksOpsional($baris['kandang'] ?? null);
        if ($kandang !== null && mb_strlen($kandang) > 100) {
            return self::gagal($tagId, 'kandang', 'kandang maksimal 100 karakter');
        }

        $status = self::parseStatus($baris['status'] ?? null);
        if ($status === null) {
            return self::gagal($tagId, 'status', 'status harus aktif, breeding_stock, atau non_aktif');
        }

        $sireTagId = self::normalisasiTeksOpsional($baris['sire_tag_id'] ?? null);
        if ($sireTagId !== null && mb_strlen($sireTagId) > 50) {
            return self::gagal($tagId, 'sire_tag_id', 'sire_tag_id maksimal 50 karakter');
        }

        $damTagId = self::normalisasiTeksOpsional($baris['dam_tag_id'] ?? null);
        if ($damTagId !== null && mb_strlen($damTagId) > 50) {
            return self::gagal($tagId, 'dam_tag_id', 'dam_tag_id maksimal 50 karakter');
        }

        $isFoundation = self::parseBooleanFoundation($baris['is_foundation_stock'] ?? null);
        if ($isFoundation === null) {
            return self::gagal($tagId, 'is_foundation_stock', 'is_foundation_stock harus bernilai ya atau tidak');
        }

        if ($isFoundation && ($sireTagId !== null || $damTagId !== null)) {
            return self::gagal($tagId, 'is_foundation_stock', 'Foundation stock tidak boleh memiliki sire_tag_id atau dam_tag_id');
        }

        return [
            'ok' => true,
            'data' => [
                'tag_id' => $tagId,
                'nama' => $nama,
                'jenis_kelamin' => $jenisKelamin,
                'tanggal_lahir' => $hasilTanggal['nilai'],
                'ras' => $ras,
                'kandang' => $kandang,
                'status' => $status,
                'sire_tag_id' => $sireTagId,
                'dam_tag_id' => $damTagId,
                'is_foundation_stock' => $isFoundation,
            ],
            'tag_id' => $tagId,
            'kolom' => null,
            'alasan' => null,
        ];
    }

    /**
     * Parse tanggal lahir: DateTimeInterface, YYYY-MM-DD, atau dd/mm/yyyy.
     * Dilarang memakai strtotime / Carbon::parse.
     *
     * @return array{ok: bool, nilai: ?string, galat: ?string}
     */
    public static function parseTanggalLahir(mixed $nilai, ?DateTimeImmutable $batasMaks = null): array
    {
        $tanggal = null;

        if ($nilai instanceof DateTimeInterface) {
            $tanggal = $nilai->format('Y-m-d');
        } elseif (is_string($nilai)) {
            $teks = trim($nilai);
            if ($teks === '') {
                return ['ok' => false, 'nilai' => null, 'galat' => 'tanggal_lahir wajib diisi'];
            }

            if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $teks, $m) === 1) {
                $tahun = (int) $m[1];
                $bulan = (int) $m[2];
                $hari = (int) $m[3];
                if (! checkdate($bulan, $hari, $tahun)) {
                    return ['ok' => false, 'nilai' => null, 'galat' => 'tanggal_lahir harus berformat YYYY-MM-DD atau dd/mm/yyyy'];
                }
                $tanggal = sprintf('%04d-%02d-%02d', $tahun, $bulan, $hari);
            } elseif (preg_match('/^(\d{1,2})\/(\d{1,2})\/(\d{4})$/', $teks, $m) === 1) {
                $hari = (int) $m[1];
                $bulan = (int) $m[2];
                $tahun = (int) $m[3];
                if (! checkdate($bulan, $hari, $tahun)) {
                    return ['ok' => false, 'nilai' => null, 'galat' => 'tanggal_lahir harus berformat YYYY-MM-DD atau dd/mm/yyyy'];
                }
                $tanggal = sprintf('%04d-%02d-%02d', $tahun, $bulan, $hari);
            } else {
                return ['ok' => false, 'nilai' => null, 'galat' => 'tanggal_lahir harus berformat YYYY-MM-DD atau dd/mm/yyyy'];
            }
        } elseif ($nilai === null) {
            return ['ok' => false, 'nilai' => null, 'galat' => 'tanggal_lahir wajib diisi'];
        } else {
            return ['ok' => false, 'nilai' => null, 'galat' => 'tanggal_lahir harus berformat YYYY-MM-DD atau dd/mm/yyyy'];
        }

        $batas = $batasMaks ?? new DateTimeImmutable('tomorrow');
        if ($tanggal > $batas->format('Y-m-d')) {
            return ['ok' => false, 'nilai' => null, 'galat' => 'tanggal_lahir tidak boleh lebih dari besok'];
        }

        return ['ok' => true, 'nilai' => $tanggal, 'galat' => null];
    }

    public static function parseJenisKelamin(mixed $nilai): ?string
    {
        $teks = mb_strtolower(trim(self::keString($nilai)));

        return match ($teks) {
            'jantan', 'betina' => $teks,
            default => null,
        };
    }

    public static function parseStatus(mixed $nilai): ?string
    {
        $teks = mb_strtolower(trim(self::keString($nilai)));
        if ($teks === '') {
            return 'aktif';
        }

        $ternormalisasi = preg_replace('/[\s-]+/', '_', $teks) ?? $teks;

        return match ($ternormalisasi) {
            'aktif', 'breeding_stock', 'non_aktif' => $ternormalisasi,
            default => null,
        };
    }

    public static function parseBooleanFoundation(mixed $nilai): ?bool
    {
        if ($nilai === null) {
            return false;
        }
        if (is_bool($nilai)) {
            return $nilai;
        }
        if (is_int($nilai) || is_float($nilai)) {
            if ((float) $nilai === 1.0) {
                return true;
            }
            if ((float) $nilai === 0.0) {
                return false;
            }

            return null;
        }

        $teks = mb_strtolower(trim(self::keString($nilai)));
        if ($teks === '') {
            return false;
        }

        return match ($teks) {
            'ya', 'iya', 'y', 'true', '1' => true,
            'tidak', 'n', 'false', '0' => false,
            default => null,
        };
    }

    /**
     * Konversi nilai sel (termasuk numerik tanpa .0) menjadi string.
     */
    public static function keString(mixed $nilai): string
    {
        if ($nilai === null) {
            return '';
        }
        if (is_string($nilai)) {
            return $nilai;
        }
        if (is_int($nilai)) {
            return (string) $nilai;
        }
        if (is_float($nilai)) {
            if (is_finite($nilai) && fmod($nilai, 1.0) === 0.0) {
                return sprintf('%.0f', $nilai);
            }

            return (string) $nilai;
        }
        if (is_bool($nilai)) {
            return $nilai ? 'true' : 'false';
        }
        if ($nilai instanceof DateTimeInterface) {
            return $nilai->format('Y-m-d');
        }

        return '';
    }

    private static function normalisasiTeksOpsional(mixed $nilai): ?string
    {
        $teks = trim(self::keString($nilai));

        return $teks === '' ? null : $teks;
    }

    private static function hapusBom(string $teks): string
    {
        if (str_starts_with($teks, "\xEF\xBB\xBF")) {
            return substr($teks, 3);
        }

        return $teks;
    }

    /**
     * @return array{ok: false, data: null, tag_id: ?string, kolom: string, alasan: string}
     */
    private static function gagal(?string $tagId, string $kolom, string $alasan): array
    {
        return [
            'ok' => false,
            'data' => null,
            'tag_id' => $tagId,
            'kolom' => $kolom,
            'alasan' => $alasan,
        ];
    }
}
