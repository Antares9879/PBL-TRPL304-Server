<?php

namespace App\Support;

/**
 * Satu sumber kebenaran untuk skema kolom, batasan, dan konstanta impor data domba (XLSX/CSV).
 */
final class DombaImportSchema
{
    public const SHEET_DATA = 'Data';

    public const SHEET_PANDUAN = 'Panduan';

    public const MAKS_BARIS = 5000;

    public const MAKS_UKURAN_KB = 10240;

    public const MAKS_ERROR_TERSIMPAN = 1000;

    public const UKURAN_CHUNK = 100;

    public const MAKS_BARIS_KOSONG_BERTURUT = 100;

    public const MAKS_XLSX_UNCOMPRESSED_BYTES = 104_857_600; // 100 MB

    public const MAKS_XLSX_ENTRI = 200;

    /**
     * Definisi kolom sesuai urutan template.
     *
     * @return list<array{
     *     nama: string,
     *     wajib: bool,
     *     batas_panjang: ?int,
     *     format: string,
     *     nilai_diterima: string,
     *     contoh: string,
     *     catatan: string,
     *     lebar_kolom: float,
     *     format_sel: ?string
     * }>
     */
    public static function kolom(): array
    {
        return [
            [
                'nama' => 'tag_id',
                'wajib' => true,
                'batas_panjang' => 50,
                'format' => 'Teks (maks 50 karakter)',
                'nilai_diterima' => 'Unik, tidak peka huruf besar/kecil',
                'contoh' => 'D-001',
                'catatan' => 'Wajib diisi. Tidak boleh duplikat dengan data di file maupun sistem.',
                'lebar_kolom' => 18.0,
                'format_sel' => '@',
            ],
            [
                'nama' => 'nama',
                'wajib' => false,
                'batas_panjang' => 100,
                'format' => 'Teks (maks 100 karakter)',
                'nilai_diterima' => 'Bebas (boleh kosong)',
                'contoh' => 'Garut Jantan 1',
                'catatan' => 'Opsional.',
                'lebar_kolom' => 22.0,
                'format_sel' => '@',
            ],
            [
                'nama' => 'jenis_kelamin',
                'wajib' => true,
                'batas_panjang' => null,
                'format' => 'Teks',
                'nilai_diterima' => 'jantan | betina',
                'contoh' => 'jantan',
                'catatan' => 'Wajib diisi (tidak peka huruf besar/kecil).',
                'lebar_kolom' => 16.0,
                'format_sel' => null,
            ],
            [
                'nama' => 'tanggal_lahir',
                'wajib' => true,
                'batas_panjang' => null,
                'format' => 'Tanggal (YYYY-MM-DD atau dd/mm/yyyy)',
                'nilai_diterima' => 'Tanggal valid, tidak melebihi besok',
                'contoh' => '2024-05-10',
                'catatan' => 'Wajib diisi. Bisa memakai sel tanggal Excel, YYYY-MM-DD, atau dd/mm/yyyy.',
                'lebar_kolom' => 18.0,
                'format_sel' => 'yyyy-mm-dd',
            ],
            [
                'nama' => 'ras',
                'wajib' => false,
                'batas_panjang' => 50,
                'format' => 'Teks (maks 50 karakter)',
                'nilai_diterima' => 'Bebas, mis. Garut, Dorper, Texel, Cross, Lokal',
                'contoh' => 'Garut',
                'catatan' => 'Opsional.',
                'lebar_kolom' => 16.0,
                'format_sel' => '@',
            ],
            [
                'nama' => 'kandang',
                'wajib' => false,
                'batas_panjang' => 100,
                'format' => 'Teks (maks 100 karakter)',
                'nilai_diterima' => 'Bebas (boleh kosong)',
                'contoh' => 'Kandang A',
                'catatan' => 'Opsional.',
                'lebar_kolom' => 18.0,
                'format_sel' => '@',
            ],
            [
                'nama' => 'status',
                'wajib' => false,
                'batas_panjang' => null,
                'format' => 'Teks',
                'nilai_diterima' => 'aktif | breeding_stock | non_aktif',
                'contoh' => 'aktif',
                'catatan' => 'Opsional. Bila kosong dianggap aktif.',
                'lebar_kolom' => 18.0,
                'format_sel' => null,
            ],
            [
                'nama' => 'sire_tag_id',
                'wajib' => false,
                'batas_panjang' => 50,
                'format' => 'Teks (maks 50 karakter)',
                'nilai_diterima' => 'tag_id pejantan (jantan) di file atau sistem',
                'contoh' => 'D-001',
                'catatan' => 'Opsional. Harus kosong bila is_foundation_stock = ya.',
                'lebar_kolom' => 18.0,
                'format_sel' => '@',
            ],
            [
                'nama' => 'dam_tag_id',
                'wajib' => false,
                'batas_panjang' => 50,
                'format' => 'Teks (maks 50 karakter)',
                'nilai_diterima' => 'tag_id induk (betina) di file atau sistem',
                'contoh' => 'D-002',
                'catatan' => 'Opsional. Harus kosong bila is_foundation_stock = ya.',
                'lebar_kolom' => 18.0,
                'format_sel' => '@',
            ],
            [
                'nama' => 'is_foundation_stock',
                'wajib' => false,
                'batas_panjang' => null,
                'format' => 'Ya/Tidak',
                'nilai_diterima' => 'ya | tidak (juga iya, y, n, true, false, 1, 0)',
                'contoh' => 'tidak',
                'catatan' => 'Opsional (kosong = tidak). Bila ya, sire_tag_id dan dam_tag_id harus kosong.',
                'lebar_kolom' => 22.0,
                'format_sel' => null,
            ],
        ];
    }

    /**
     * @return list<string>
     */
    public static function namaKolom(): array
    {
        return array_column(self::kolom(), 'nama');
    }

    /**
     * @return list<string>
     */
    public static function kolomWajib(): array
    {
        $wajib = [];
        foreach (self::kolom() as $def) {
            if ($def['wajib']) {
                $wajib[] = $def['nama'];
            }
        }

        return $wajib;
    }

    /**
     * @return array<string, ?int>
     */
    public static function batasPanjang(): array
    {
        $batas = [];
        foreach (self::kolom() as $def) {
            if ($def['batas_panjang'] !== null) {
                $batas[$def['nama']] = $def['batas_panjang'];
            }
        }

        return $batas;
    }
}
