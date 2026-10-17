<?php

namespace Tests\Unit\Support;

use App\Enums\CatatanAgregasi;
use App\Enums\StatusDataPerforma;
use App\Support\PerformaScoreCalculator;
use PHPUnit\Framework\TestCase;

class PerformaScoreCalculatorTest extends TestCase
{
    /** @return list<array{id:int,jenis_kelamin:string}> */
    private function populasi(int $betina, int $jantan, int $mulai = 1): array
    {
        $p = [];
        for ($i = 0; $i < $betina; $i++) {
            $p[] = ['id' => $mulai + $i, 'jenis_kelamin' => 'betina'];
        }
        for ($i = 0; $i < $jantan; $i++) {
            $p[] = ['id' => $mulai + 1000 + $i, 'jenis_kelamin' => 'jantan'];
        }

        return $p;
    }

    public function test_persentil_midrank_dan_semua_sama_0_5(): void
    {
        $this->assertSame([1 => 0.0, 2 => 0.5, 3 => 1.0], PerformaScoreCalculator::persentil([1 => 10.0, 2 => 20.0, 3 => 30.0]));
        $this->assertSame([1 => 0.5, 2 => 0.5], PerformaScoreCalculator::persentil([1 => 7.0, 2 => 7.0]));
        // seri di tengah: 1 < (2,3 sama) < 4 → (0,5; 0,5) di tengah
        $p = PerformaScoreCalculator::persentil([1 => 1.0, 2 => 5.0, 3 => 5.0, 4 => 9.0]);
        $this->assertEqualsWithDelta(1.5 / 3, $p[2], 1e-12);
        $this->assertEqualsWithDelta(1.5 / 3, $p[3], 1e-12);
    }

    public function test_normalisasi_per_jenis_kelamin_bukan_campur(): void
    {
        // jantan jauh lebih berat; tanpa pemisahan jantan terbawah masih di atas semua betina
        $pop = $this->populasi(10, 10);
        $sapih = [];
        foreach ($pop as $i => $p) {
            $sapih[$p['id']] = $p['jenis_kelamin'] === 'jantan' ? 40.0 + $i : 20.0 + $i;
        }

        $h = (new PerformaScoreCalculator)->hitung($pop, $sapih, []);

        $this->assertSame(0.0, $h[1]['skor']);      // betina terendah
        $this->assertSame(1.0, $h[10]['skor']);     // betina tertinggi
        $this->assertSame(0.0, $h[1000 + 1]['skor']); // jantan terendah pun 0 di kelompoknya
    }

    public function test_kelompok_di_bawah_minimal_individu_tidak_cukup_bukan_0_5(): void
    {
        $pop = $this->populasi(9, 0);
        $sapih = [];
        foreach ($pop as $p) {
            $sapih[$p['id']] = 20.0 + $p['id'];
        }

        $h = (new PerformaScoreCalculator(minimalIndividu: 10))->hitung($pop, $sapih, []);

        foreach ($h as $r) {
            $this->assertNull($r['skor']);
            $this->assertSame(StatusDataPerforma::TidakCukup, $r['status']);
            $this->assertNull($r['catatan']);
        }
    }

    public function test_tanpa_trait_sama_sekali_tidak_cukup(): void
    {
        $h = (new PerformaScoreCalculator)->hitung($this->populasi(12, 0), [], []);

        $this->assertSame(StatusDataPerforma::TidakCukup, $h[1]['status']);
        $this->assertNull($h[1]['skor']);
    }

    public function test_induk_dengan_hanya_jumlah_anak_langsung_dan_cukup(): void
    {
        $pop = $this->populasi(10, 0);
        $anak = [];
        foreach ($pop as $i => $p) {
            $anak[$p['id']] = 1.0 + $i / 10;
        }

        $h = (new PerformaScoreCalculator)->hitung($pop, [], $anak);

        $this->assertSame(StatusDataPerforma::Cukup, $h[1]['status']);
        $this->assertSame(CatatanAgregasi::Langsung, $h[1]['catatan']);
        $this->assertSame(0.0, $h[1]['skor']);
        $this->assertSame(1.0, $h[10]['skor']);
    }

    public function test_pejantan_dengan_hanya_jumlah_anak_cukup_tapi_ditandai_tidak_langsung(): void
    {
        $pop = $this->populasi(0, 10);
        $anak = [];
        foreach ($pop as $i => $p) {
            $anak[$p['id']] = 1.0 + $i / 10;
        }

        $h = (new PerformaScoreCalculator)->hitung($pop, [], $anak);

        $this->assertSame(StatusDataPerforma::Cukup, $h[1001]['status']);
        $this->assertSame(CatatanAgregasi::TidakLangsung, $h[1001]['catatan']);
    }

    public function test_bobot_pejantan_jumlah_anak_setengah_dari_sapih(): void
    {
        $pop = $this->populasi(0, 10);
        $sapih = [];
        $anak = [];
        foreach ($pop as $i => $p) {
            $sapih[$p['id']] = (float) $i;          // persentil naik 0..1
            $anak[$p['id']] = (float) (9 - $i);     // persentil turun 1..0
        }

        $h = (new PerformaScoreCalculator)->hitung($pop, $sapih, $anak);

        // id pertama: sapih persentil 0 (bobot 1), anak persentil 1 (bobot 0,5) → 0,5/1,5
        $this->assertEqualsWithDelta(0.5 / 1.5, $h[1001]['skor'], 1e-4);
        $this->assertSame(CatatanAgregasi::TidakLangsung, $h[1001]['catatan']);
    }

    public function test_pejantan_dengan_hanya_sapih_langsung(): void
    {
        $pop = $this->populasi(0, 10);
        $sapih = [];
        foreach ($pop as $i => $p) {
            $sapih[$p['id']] = (float) $i;
        }

        $h = (new PerformaScoreCalculator)->hitung($pop, $sapih, []);

        $this->assertSame(CatatanAgregasi::Langsung, $h[1001]['catatan']);
    }

    public function test_trait_milik_individu_di_luar_populasi_diabaikan(): void
    {
        $pop = $this->populasi(10, 0);
        $sapih = [999999 => 50.0];
        foreach ($pop as $p) {
            $sapih[$p['id']] = 20.0 + $p['id'];
        }

        $h = (new PerformaScoreCalculator)->hitung($pop, $sapih, []);

        $this->assertArrayNotHasKey(999999, $h);
        $this->assertSame(1.0, $h[10]['skor']);
    }
}
