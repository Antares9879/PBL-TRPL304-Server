<?php

namespace App\Services;

use App\Enums\JenisKelamin;
use App\Enums\StatusVerifikasi;
use App\Models\Domba;
use App\Queries\KekerabatanCacheQuery;
use App\Support\KekerabatanCalculator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Modul 7 — kekerabatan. Mode 1 (cek pasangan), pasangan untuk satu basis (Mode 2/3), dan recompute cache.
 * Cache hanya berisi jantan × betina breeding stock aktif terverifikasi (pasangan_id_1 = jantan, pasangan_id_2 = betina).
 * Seluruh tulis-cache dilindungi satu lock (cache driver `database` → cache_locks) dan satu transaksi.
 */
class KekerabatanService
{
    private const LOCK = 'kekerabatan-recompute';

    public function __construct(private readonly KekerabatanCacheQuery $cache) {}

    // ------------------------------------------------------------------ baca

    /**
     * Mode 1. Urutan $a/$b bebas. Baca cache; bila pasangan tak ada di cache hitung langsung untuk pasangan itu saja.
     *
     * Sebelum mencari hasil, metode ini memastikan kedua domba berbeda jenis kelamin
     * dan sudah terverifikasi, lalu menormalkan urutan menjadi jantan × betina.
     * Nilai sumber menjelaskan apakah hasil dibaca dari cache atau dihitung saat request.
     *
     * @param  Domba  $a  Individu pertama; urutannya tidak memengaruhi hasil.
     * @param  Domba  $b  Individu kedua; harus berbeda jenis kelamin dari $a.
     * @return array{nilai_f:float, label_risiko:string, tingkat_kepercayaan_data:string, sumber:string}
     */
    public function cek(Domba $a, Domba $b): array
    {
        if ($a->jenis_kelamin === $b->jenis_kelamin) {
            throw ValidationException::withMessages(['domba_b' => ['Kedua individu harus berjenis kelamin berbeda.']]);
        }
        foreach (['domba_a' => $a, 'domba_b' => $b] as $kolom => $d) {
            if ($d->status_verifikasi === StatusVerifikasi::Pending) {
                throw ValidationException::withMessages([$kolom => ['Domba belum diverifikasi admin; silsilahnya belum bisa dipakai.']]);
            }
        }

        [$jantan, $betina] = $a->jenis_kelamin === JenisKelamin::Jantan ? [$a, $b] : [$b, $a];

        $ada = $this->cache->find($jantan->id, $betina->id);
        if ($ada !== null) {
            return $ada + ['sumber' => 'cache'];
        }

        $k = $this->kalkulator();
        $f = $k->nilaiF($jantan->id, $betina->id, $this->presisi());

        return [
            'nilai_f' => $f,
            'label_risiko' => $this->label($f),
            'tingkat_kepercayaan_data' => $k->kepercayaanPasangan($jantan->id, $betina->id)->value,
            'sumber' => 'hitung_langsung',
        ];
    }

    /**
     * Semua pasangan basis × lawan jenis breeding stock (Mode 2/3). Dari cache bila lengkap, selain itu hitung langsung
     * (≤ jumlah lawan jenis, bukan seluruh populasi).
     *
     * Cache hanya digunakan bila basis termasuk breeding stock dan hasilnya mencakup
     * semua kandidat yang masih layak. Jika tidak, seluruh pasangan untuk basis ini
     * dihitung langsung agar daftar rekomendasi tetap lengkap.
     *
     * @param  Domba  $basis  Individu yang menjadi acuan perhitungan.
     * @return array{pasangan:list<array{lawan_id:int, nilai_f:float, label_risiko:string, tingkat_kepercayaan_data:string}>, sumber:string}
     */
    public function pasanganBasis(Domba $basis): array
    {
        $set = $this->cache->idBreeding();
        $basisJantan = $basis->jenis_kelamin === JenisKelamin::Jantan;
        $lawan = $basisJantan ? $set['betina'] : $set['jantan'];
        if ($lawan === []) {
            return ['pasangan' => [], 'sumber' => 'cache'];
        }

        $layak = array_flip($lawan);
        $dariCache = array_values(array_filter(
            $this->cache->untukBasis($basis->id, $basis->jenis_kelamin->value),
            fn (array $r): bool => isset($layak[$r['lawan_id']]),
        ));
        $basisBreeding = in_array($basis->id, $basisJantan ? $set['jantan'] : $set['betina'], true);

        if ($basisBreeding && count($dariCache) === count($lawan)) {
            return ['pasangan' => $dariCache, 'sumber' => 'cache'];
        }

        $k = $this->kalkulator();
        $pasangan = [];
        foreach ($lawan as $lawanId) {
            [$j, $b] = $basisJantan ? [$basis->id, $lawanId] : [$lawanId, $basis->id];
            $f = $k->nilaiF($j, $b, $this->presisi());
            $pasangan[] = [
                'lawan_id' => $lawanId,
                'nilai_f' => $f,
                'label_risiko' => $this->label($f),
                'tingkat_kepercayaan_data' => $k->kepercayaanPasangan($j, $b)->value,
            ];
        }

        return ['pasangan' => $pasangan, 'sumber' => 'hitung_langsung'];
    }

    // ------------------------------------------------------------------ tulis (recompute)

    /**
     * Recompute penuh: upsert seluruh jantan × betina breeding stock + hapus baris basi, SATU transaksi
     * (pembaca tidak pernah melihat cache setengah jadi).
     *
     * Satu lock mencegah recompute bersamaan. Daftar breeding stock diambil sebelum
     * transaksi, lalu setiap pasangan dihitung dan ditulis per batch; setelah itu
     * entri yang tidak lagi mewakili pasangan layak dihapus.
     *
     * @return array{baris:int, jantan:int, betina:int, detik:float, memori_mb:float}
     */
    public function hitungPenuh(): array
    {
        return $this->denganLock(function (): array {
            $mulai = microtime(true);
            $set = $this->cache->idBreeding();
            $k = $this->kalkulator();
            $stempel = now()->format('Y-m-d H:i:s');
            $jumlah = 0;

            DB::transaction(function () use ($set, $k, $stempel, &$jumlah): void {
                foreach ($set['jantan'] as $jantanId) {
                    $baris = [];
                    foreach ($set['betina'] as $betinaId) {
                        $baris[] = $this->barisCache($k, $jantanId, $betinaId, $stempel);
                    }
                    $this->cache->upsertBatch($baris);
                    $jumlah += count($baris);
                }
                $this->cache->hapusBasi($set['jantan'], $set['betina']);
            });

            $hasil = [
                'baris' => $jumlah,
                'jantan' => count($set['jantan']),
                'betina' => count($set['betina']),
                'detik' => round(microtime(true) - $mulai, 2),
                'memori_mb' => round(memory_get_peak_usage(true) / 1048576, 1),
            ];
            Log::info('Recompute kekerabatan penuh selesai', $hasil);

            return $hasil;
        });
    }

    /**
     * Recompute inkremental satu individu: hapus semua pasangannya, lalu sisipkan ulang bila ia masih
     * breeding stock aktif terverifikasi. Dipakai setelah verify / deactivate.
     *
     * Jika individu tidak lagi layak, seluruh entri cache yang melibatkannya dihapus.
     * Jika masih layak, pasangan dengan semua breeding stock lawan jenis dihitung ulang;
     * penghapusan dan penulisan dilakukan bersama dalam satu transaksi.
     *
     * @param  int  $dombaId  ID individu yang berubah status.
     * @return array{baris:int}
     */
    public function hitungInkremental(int $dombaId): array
    {
        return $this->denganLock(function () use ($dombaId): array {
            $info = $this->cache->infoDomba($dombaId);
            $layak = $info !== null && $info['status'] === 'breeding_stock' && $info['status_verifikasi'] === 'terverifikasi';

            if (! $layak) {
                $this->cache->hapusUntuk($dombaId);

                return ['baris' => 0];
            }

            $set = $this->cache->idBreeding();
            $jantan = $info['jenis_kelamin'] === 'jantan';
            $lawan = $jantan ? $set['betina'] : $set['jantan'];
            $k = $this->kalkulator();
            $stempel = now()->format('Y-m-d H:i:s');

            $baris = [];
            foreach ($lawan as $lawanId) {
                [$j, $b] = $jantan ? [$dombaId, $lawanId] : [$lawanId, $dombaId];
                $baris[] = $this->barisCache($k, $j, $b, $stempel);
            }

            DB::transaction(function () use ($dombaId, $baris): void {
                $this->cache->hapusUntuk($dombaId);
                $this->cache->upsertBatch($baris);
            });

            return ['baris' => count($baris)];
        });
    }

    // ------------------------------------------------------------------ internal

    /**
     * Menghitung satu pasangan jantan × betina dan membentuk baris cache yang konsisten.
     *
     * @param  KekerabatanCalculator  $k  Kalkulator yang menggunakan silsilah dan konfigurasi saat ini.
     * @param  int  $jantanId  ID pejantan.
     * @param  int  $betinaId  ID induk.
     * @param  string  $stempel  Waktu perhitungan yang sama untuk seluruh batch.
     * @return array{pasangan_id_1:int, pasangan_id_2:int, nilai_f:float, label_risiko:string, tingkat_kepercayaan_data:string, terakhir_dihitung:string}
     */
    private function barisCache(KekerabatanCalculator $k, int $jantanId, int $betinaId, string $stempel): array
    {
        $f = $k->nilaiF($jantanId, $betinaId, $this->presisi());

        return [
            'pasangan_id_1' => $jantanId,
            'pasangan_id_2' => $betinaId,
            'nilai_f' => $f,
            'label_risiko' => $this->label($f),
            'tingkat_kepercayaan_data' => $k->kepercayaanPasangan($jantanId, $betinaId)->value,
            'terakhir_dihitung' => $stempel,
        ];
    }

    /**
     * Membuat kalkulator dari silsilah yang tersedia dan ambang kepercayaan konfigurasi.
     */
    private function kalkulator(): KekerabatanCalculator
    {
        return new KekerabatanCalculator(
            $this->cache->silsilah(),
            (int) config('kekerabatan.kepercayaan.generasi'),
            (float) config('kekerabatan.kepercayaan.tinggi_minimal'),
            (float) config('kekerabatan.kepercayaan.sedang_minimal'),
        );
    }

    /**
     * Menghasilkan label risiko yang sama untuk hasil cache dan hitung langsung.
     * Nilai F sudah dibulatkan oleh KekerabatanCalculator::nilaiF().
     */
    private function label(float $f): string
    {
        return KekerabatanCalculator::label(
            $f,
            (float) config('kekerabatan.label.aman_di_bawah'),
            (float) config('kekerabatan.label.berisiko_di_atas'),
        )->value;
    }

    private function presisi(): int
    {
        return (int) config('kekerabatan.presisi_f');
    }

    /**
     * Menjalankan operasi penulisan cache dengan lock recompute bersama.
     * Lock menserialisasi penulisan; waktu tunggu dan TTL diambil dari konfigurasi.
     *
     * @template T
     *
     * @param  callable():T  $kerja
     * @return T Hasil callback setelah memperoleh lock.
     */
    private function denganLock(callable $kerja): mixed
    {
        return Cache::lock(self::LOCK, (int) config('kekerabatan.lock.ttl_detik'))
            ->block((int) config('kekerabatan.lock.tunggu_detik'), $kerja);
    }
}
