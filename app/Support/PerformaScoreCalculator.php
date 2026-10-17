<?php

namespace App\Support;

use App\Enums\CatatanAgregasi;
use App\Enums\StatusDataPerforma;

/**
 * Skor performa per individu (Modul 7 Mode 3) — murni PHP.
 *
 * Trait: berat_sapih (langsung) dan rata-rata jumlah anak per kelahiran
 * (induk = langsung, pejantan = tidak_langsung → bobot lebih rendah).
 * Normalisasi = persentil (mid-rank) PER JENIS KELAMIN di antara individu yang punya trait itu;
 * kelompok dengan individu < $minimalIndividu dianggap tidak punya trait (bukan diisi 0/0,5).
 * status_data = cukup bila ada >= 1 trait tersedia (termasuk hanya trait tidak langsung, sesuai dokumen desain).
 */
final class PerformaScoreCalculator
{
    public function __construct(
        private readonly int $minimalIndividu = 10,
        private readonly float $bobotSapih = 1.0,
        private readonly float $bobotAnakInduk = 1.0,
        private readonly float $bobotAnakPejantan = 0.5,
    ) {}

    /**
     * @param  list<array{id:int, jenis_kelamin:string}>  $populasi  breeding stock aktif terverifikasi
     * @param  array<int,float>  $beratSapih  id => berat (kg)
     * @param  array<int,float>  $rataAnak  id => rata-rata jumlah anak per kelahiran (induk dari sisi dam, pejantan dari sisi sire)
     * @return array<int,array{skor:?float, status:StatusDataPerforma, catatan:?CatatanAgregasi}>
     */
    public function hitung(array $populasi, array $beratSapih, array $rataAnak): array
    {
        $jenis = [];
        foreach ($populasi as $p) {
            $jenis[(int) $p['id']] = $p['jenis_kelamin'];
        }

        $persentilSapih = $this->persentilPerJenis($jenis, $beratSapih);
        $persentilAnak = $this->persentilPerJenis($jenis, $rataAnak);

        $hasil = [];
        foreach ($jenis as $id => $jk) {
            $jumlah = 0.0;
            $bobot = 0.0;
            $pakaiAnak = false;

            if (isset($persentilSapih[$id])) {
                $jumlah += $this->bobotSapih * $persentilSapih[$id];
                $bobot += $this->bobotSapih;
            }
            if (isset($persentilAnak[$id])) {
                $w = $jk === 'betina' ? $this->bobotAnakInduk : $this->bobotAnakPejantan;
                $jumlah += $w * $persentilAnak[$id];
                $bobot += $w;
                $pakaiAnak = true;
            }

            if ($bobot <= 0.0) {
                $hasil[$id] = ['skor' => null, 'status' => StatusDataPerforma::TidakCukup, 'catatan' => null];

                continue;
            }

            $hasil[$id] = [
                'skor' => round($jumlah / $bobot, 4),
                'status' => StatusDataPerforma::Cukup,
                'catatan' => ($jk === 'jantan' && $pakaiAnak) ? CatatanAgregasi::TidakLangsung : CatatanAgregasi::Langsung,
            ];
        }

        return $hasil;
    }

    /**
     * @param  array<int,string>  $jenis  id => jenis_kelamin
     * @param  array<int,float>  $nilai  id => nilai trait
     * @return array<int,float> id => persentil 0..1
     */
    public function persentilPerJenis(array $jenis, array $nilai): array
    {
        $kelompok = [];
        foreach ($nilai as $id => $v) {
            if (isset($jenis[$id])) {
                $kelompok[$jenis[$id]][$id] = $v;
            }
        }

        $hasil = [];
        foreach ($kelompok as $anggota) {
            if (count($anggota) < max($this->minimalIndividu, 2)) {
                continue;
            }
            foreach (self::persentil($anggota) as $id => $p) {
                $hasil[$id] = $p;
            }
        }

        return $hasil;
    }

    /**
     * Persentil mid-rank: (jumlah lebih kecil + (jumlah sama − 1)/2) / (n − 1). Semua sama → 0,5.
     *
     * @param  array<int,float>  $nilai  (n >= 2)
     * @return array<int,float>
     */
    public static function persentil(array $nilai): array
    {
        $n = count($nilai);
        $urut = [];
        foreach ($nilai as $id => $v) {
            $urut[] = [round((float) $v, 6), $id];
        }
        usort($urut, fn (array $a, array $b): int => [$a[0], $a[1]] <=> [$b[0], $b[1]]);

        $hasil = [];
        $i = 0;
        while ($i < $n) {
            $j = $i;
            while ($j < $n && $urut[$j][0] === $urut[$i][0]) {
                $j++;
            }
            $p = (float) (($i + ($j - $i - 1) / 2) / ($n - 1));
            for ($k = $i; $k < $j; $k++) {
                $hasil[$urut[$k][1]] = $p;
            }
            $i = $j;
        }

        return $hasil;
    }
}
