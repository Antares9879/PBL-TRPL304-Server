<?php

namespace App\Services;

use App\Enums\StatusDomba;
use App\Models\Domba;
use App\Models\PerformaDomba;
use App\Models\RiwayatPerkawinan;
use Illuminate\Support\Facades\DB;

class PerformaScoreService
{
    /**
     * Hitung ulang skor performa seluruh populasi breeding stock aktif
     */
    public function recomputeAll(): void
    {
        $dombas = Domba::where('status', StatusDomba::BreedingStock)->get();

        // Cari nilai max/min populasi untuk normalisasi
        // 1. Berat sapih / maksimum dari PerformaDomba
        $maxBerat = PerformaDomba::max('berat') ?? 1;

        // 2. Jumlah anak per kelahiran dari RiwayatPerkawinan
        $statsAnak = DB::select('
            SELECT r.id, count(d.id) as jml_anak
            FROM riwayat_perkawinan r
            LEFT JOIN domba d ON d.riwayat_perkawinan_id = r.id
            GROUP BY r.id
        ');
        $maxAnak = 1;
        foreach ($statsAnak as $stat) {
            if ($stat->jml_anak > $maxAnak) {
                $maxAnak = $stat->jml_anak;
            }
        }

        foreach ($dombas as $domba) {
            $this->hitungSkorIndividu($domba, $maxBerat, $maxAnak);
        }
    }

    protected function hitungSkorIndividu(Domba $domba, $maxBerat, $maxAnak): void
    {
        // 1. Ambil rata-rata berat
        $avgBerat = PerformaDomba::where('domba_id', $domba->id)->avg('berat') ?? 0;

        // 2. Ambil fekunditas (jumlah anak)
        $avgAnak = 0;
        $isLangsung = null;

        if ($domba->jenis_kelamin === 'betina') {
            $perkawinans = RiwayatPerkawinan::where('dam_id', $domba->id)->pluck('id');
            if ($perkawinans->count() > 0) {
                $jmlAnak = Domba::whereIn('riwayat_perkawinan_id', $perkawinans)->count();
                $avgAnak = $jmlAnak / $perkawinans->count();
                $isLangsung = 'langsung';
            }
        } else {
            $perkawinans = RiwayatPerkawinan::where('sire_id', $domba->id)->pluck('id');
            if ($perkawinans->count() > 0) {
                $jmlAnak = Domba::whereIn('riwayat_perkawinan_id', $perkawinans)->count();
                $avgAnak = $jmlAnak / $perkawinans->count();
                $isLangsung = 'tidak_langsung';
            }
        }

        // Jika tidak ada data performa sama sekali, status = tidak_cukup
        if ($avgBerat == 0 && $avgAnak == 0) {
            DB::table('skor_performa')->updateOrInsert(
                ['domba_id' => $domba->id],
                [
                    'skor_performa' => null,
                    'status_data' => 'tidak_cukup',
                    'catatan_agregasi' => null,
                    'terakhir_dihitung' => now(),
                ]
            );

            return;
        }

        // Normalisasi
        $normBerat = $avgBerat / $maxBerat;
        $normAnak = $avgAnak / $maxAnak;

        // Pembobotan sederhana (misal 50-50, bisa diadjust)
        $skor = ($normBerat * 0.5) + ($normAnak * 0.5);
        if ($domba->jenis_kelamin === 'jantan' && $isLangsung === 'tidak_langsung') {
            // Beri bobot lebih rendah untuk pejantan pada trait anak
            $skor = ($normBerat * 0.7) + ($normAnak * 0.3);
        }

        DB::table('skor_performa')->updateOrInsert(
            ['domba_id' => $domba->id],
            [
                'skor_performa' => min($skor, 1.0),
                'status_data' => 'cukup',
                'catatan_agregasi' => $isLangsung,
                'terakhir_dihitung' => now(),
            ]
        );
    }
}
