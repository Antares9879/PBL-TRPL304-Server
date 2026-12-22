<?php

namespace App\Services;

use App\Enums\ModeRekomendasi;
use App\Enums\ProfilBobot;
use App\Enums\StatusVerifikasi;
use App\Models\Domba;
use App\Queries\KekerabatanCacheQuery;
use App\Support\RekomendasiRanker;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Mode 2 (ranking F) dan Mode 3 (indeks gabungan) untuk satu basis.
 * Seluruh kandidat (≤ ±731 lawan jenis) dimuat lalu dipaginasi di PHP dengan kursor keyset — PENYIMPANGAN dari konvensi 11
 * (cursorPaginate): urutan Mode 3 berbasis ekspresi, dan jalur hitung-langsung tak punya query untuk dipaginasi.
 * Mode 2 memakai mekanisme yang sama agar klien hanya melihat satu skema kursor.
 */
class RekomendasiService
{
    public function __construct(
        private readonly KekerabatanService $kekerabatan,
        private readonly KekerabatanCacheQuery $cache,
    ) {}

    /**
     * Menyusun halaman rekomendasi kandidat lawan jenis untuk Mode 2 atau Mode 3.
     *
     * Alur: pastikan basis sudah terverifikasi dan kursor cocok dengan mode/profil;
     * ambil nilai F setiap pasangan dari cache atau hitung langsung; muat atribut
     * performa basis dan kandidat sekaligus; lalu urutkan dan paginasi hasil.
     * Basis tidak harus berstatus breeding stock, sedangkan kandidat mengikuti
     * daftar breeding stock terverifikasi dari KekerabatanService.
     *
     * Pada Mode 3, skor performa pasangan adalah rata-rata skor basis dan kandidat.
     * Jika salah satu pihak tidak memiliki data performa yang cukup, skor pasangan
     * dan indeks gabungan tetap null, bukan diganti dengan nilai default.
     *
     * @param  Domba  $basis  Individu yang menjadi acuan rekomendasi.
     * @param  ModeRekomendasi  $mode  Mode kekerabatan (F) atau gabungan (F dan performa).
     * @param  ProfilBobot  $profil  Bobot komponen indeks gabungan pada Mode 3.
     * @param  ?string  $kursor  Kursor opaque dari halaman sebelumnya, jika ada.
     * @param  int  $limit  Jumlah maksimum item dalam halaman.
     * @return array{
     *     items:list<array<string,mixed>>,
     *     next_cursor:?string,
     *     has_more:bool,
     *     sumber:string,
     *     total_kandidat:int
     * } Item telah diurutkan; total_kandidat menghitung seluruh kandidat sebelum paginasi.
     */
    public function rekomendasi(Domba $basis, ModeRekomendasi $mode, ProfilBobot $profil, ?string $kursor, int $limit): array
    {
        if ($basis->status_verifikasi === StatusVerifikasi::Pending) {
            throw ValidationException::withMessages(['domba_id' => ['Domba belum diverifikasi admin; silsilahnya belum bisa dipakai.']]);
        }

        $gabungan = $mode === ModeRekomendasi::Gabungan;
        $konteks = $gabungan ? "gabungan|{$profil->value}" : 'kekerabatan';

        $tuple = null;
        if ($kursor !== null && $kursor !== '') {
            try {
                $tuple = RekomendasiRanker::decodeKursor($kursor, $konteks);
            } catch (InvalidArgumentException $e) {
                throw ValidationException::withMessages(['cursor' => [$e->getMessage()]]);
            }
        }

        ['pasangan' => $pasangan, 'sumber' => $sumber] = $this->kekerabatan->pasanganBasis($basis);
        // Atribut basis dan seluruh kandidat dimuat bersama agar skor Mode 3 dapat dihitung tanpa query per kandidat.
        $atribut = $this->cache->atributDenganSkor(array_merge(
            array_column($pasangan, 'lawan_id'),
            [$basis->id],
        ));
        $skorBasis = $atribut[$basis->id] ?? null;
        $fMaks = (float) config('kekerabatan.f_maksimum_normalisasi');

        $item = [];
        foreach ($pasangan as $p) {
            $a = $atribut[$p['lawan_id']] ?? ['tag_id' => null, 'skor_performa' => null, 'status_data' => null, 'catatan_agregasi' => null];
            $baris = [
                'domba_id' => $p['lawan_id'],
                'tag_id' => $a['tag_id'],
                'nilai_f' => $p['nilai_f'],
                'label_risiko' => $p['label_risiko'],
                'tingkat_kepercayaan_data' => $p['tingkat_kepercayaan_data'],
            ];

            if ($gabungan) {
                // Skor pasangan hanya bermakna bila data performa kedua individu cukup.
                $skorB = ($skorBasis['status_data'] ?? null) === 'cukup' ? $skorBasis['skor_performa'] : null;
                $skorK = ($a['status_data'] ?? null) === 'cukup' ? $a['skor_performa'] : null;
                $skorP = ($skorB !== null && $skorK !== null) ? round(($skorB + $skorK) / 2, 4) : null;

                $baris += [
                    'skor_performa' => $skorP,
                    'skor_basis' => $skorB,
                    'skor_kandidat' => $skorK,
                    'status_data_performa' => $skorP !== null ? 'cukup' : 'tidak_cukup',
                    'status_data_basis' => $skorB !== null ? 'cukup' : 'tidak_cukup',
                    'status_data_kandidat' => $skorK !== null ? 'cukup' : 'tidak_cukup',
                    'agregasi_tidak_langsung' => ($skorBasis['catatan_agregasi'] ?? null) === 'tidak_langsung'
                        || ($a['catatan_agregasi'] ?? null) === 'tidak_langsung',
                    'indeks_gabungan' => RekomendasiRanker::indeks($p['nilai_f'], $skorP, $profil, $fMaks),
                ];
            }

            $item[] = $baris;
        }

        // Ranker menerapkan urutan mode yang sesuai dan melanjutkan hasil setelah kunci kursor.
        $h = RekomendasiRanker::halaman($item, $gabungan, $tuple, $limit);

        return [
            'items' => $h['items'],
            'next_cursor' => ($h['ada_lagi'] && $h['terakhir'] !== null) ? RekomendasiRanker::encodeKursor($h['terakhir'], $konteks) : null,
            'has_more' => $h['ada_lagi'],
            'sumber' => $sumber,
            'total_kandidat' => count($item),
        ];
    }
}
