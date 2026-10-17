<?php

namespace App\Services;

use App\Queries\ReproduksiQuery;
use App\Queries\SkorPerformaQuery;
use App\Support\PerformaScoreCalculator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Recompute skor performa (renormalisasi PENUH populasi breeding stock aktif terverifikasi).
 * Dijadwalkan harian + setelah import; BUKAN per entri performa (normalisasi persentil bergantung pada seluruh populasi).
 */
class PerformaScoreService
{
    private const LOCK = 'skor-performa-recompute';

    public function __construct(
        private readonly SkorPerformaQuery $skor,
        private readonly ReproduksiQuery $reproduksi,
    ) {}

    /** @return array{individu:int, cukup:int, tidak_cukup:int, detik:float} */
    public function hitungSemua(): array
    {
        return Cache::lock(self::LOCK, (int) config('kekerabatan.lock.ttl_detik'))
            ->block((int) config('kekerabatan.lock.tunggu_detik'), function (): array {
                $mulai = microtime(true);
                $c = config('kekerabatan.performa');

                $populasi = $this->skor->populasi();
                $sapih = $this->skor->beratSapih((int) $c['sapih_umur_min'], (int) $c['sapih_umur_maks'], (int) $c['sapih_umur_acuan']);

                // Sisi induk hanya untuk betina, sisi pejantan hanya untuk jantan (data buruk: sire_id menunjuk betina diabaikan).
                $perInduk = $this->reproduksi->rataAnakPerInduk();
                $perPejantan = $this->reproduksi->rataAnakPerPejantan();
                $rataAnak = [];
                foreach ($populasi as $p) {
                    $sumber = $p['jenis_kelamin'] === 'betina' ? $perInduk : $perPejantan;
                    if (isset($sumber[$p['id']])) {
                        $rataAnak[$p['id']] = $sumber[$p['id']];
                    }
                }

                $hasil = (new PerformaScoreCalculator(
                    (int) $c['minimal_individu_per_trait'],
                    (float) $c['bobot_sapih'],
                    (float) $c['bobot_jumlah_anak_induk'],
                    (float) $c['bobot_jumlah_anak_pejantan'],
                ))->hitung($populasi, $sapih, $rataAnak);

                $stempel = now()->format('Y-m-d H:i:s');
                $baris = [];
                $cukup = 0;
                foreach ($hasil as $id => $r) {
                    $cukup += $r['skor'] !== null ? 1 : 0;
                    $baris[] = [
                        'domba_id' => $id,
                        'skor_performa' => $r['skor'],
                        'status_data' => $r['status']->value,
                        'catatan_agregasi' => $r['catatan']?->value,
                        'terakhir_dihitung' => $stempel,
                    ];
                }

                DB::transaction(fn () => $this->skor->tulis($baris, array_keys($hasil)));

                $ringkas = [
                    'individu' => count($baris),
                    'cukup' => $cukup,
                    'tidak_cukup' => count($baris) - $cukup,
                    'detik' => round(microtime(true) - $mulai, 2),
                ];
                Log::info('Recompute skor performa selesai', $ringkas);

                return $ringkas;
            });
    }
}
