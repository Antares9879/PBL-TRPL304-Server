<?php

namespace Tests\Unit\Support;

use App\Enums\ProfilBobot;
use App\Support\RekomendasiRanker;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class RekomendasiRankerTest extends TestCase
{
    public function test_indeks_per_profil_dan_f_normalized_tetap(): void
    {
        // F = 0,0625 → F_norm = 0,25 ; skor pasangan 0,8
        $this->assertSame(0.5 * 0.75 + 0.5 * 0.8, RekomendasiRanker::indeks(0.0625, 0.8, ProfilBobot::Seimbang));
        $this->assertSame(round(0.7 * 0.75 + 0.3 * 0.8, 4), RekomendasiRanker::indeks(0.0625, 0.8, ProfilBobot::Konservatif));
        $this->assertSame(round(0.3 * 0.75 + 0.7 * 0.8, 4), RekomendasiRanker::indeks(0.0625, 0.8, ProfilBobot::FokusMutu));
        // F ≥ 0,25 dipotong di 1 → komponen kekerabatan 0, tidak negatif
        $this->assertSame(0.4, RekomendasiRanker::indeks(0.375, 0.8, ProfilBobot::Seimbang));
        // F_normalized tidak bergantung pada kandidat lain
        $this->assertSame(RekomendasiRanker::fNormal(0.125), RekomendasiRanker::fNormal(0.125));
        $this->assertSame(0.5, RekomendasiRanker::fNormal(0.125));
    }

    public function test_skor_pasangan_null_menghasilkan_indeks_null_bukan_nol(): void
    {
        $this->assertNull(RekomendasiRanker::indeks(0.0, null, ProfilBobot::Seimbang));
    }

    public function test_mode2_urut_f_naik_lalu_id_naik(): void
    {
        $item = [
            ['domba_id' => 5, 'nilai_f' => 0.125],
            ['domba_id' => 3, 'nilai_f' => 0.0],
            ['domba_id' => 2, 'nilai_f' => 0.0],
            ['domba_id' => 9, 'nilai_f' => 0.0625],
        ];

        $h = RekomendasiRanker::halaman($item, false, null, 10);

        $this->assertSame([2, 3, 9, 5], array_column($h['items'], 'domba_id'));
        $this->assertFalse($h['ada_lagi']);
    }

    public function test_mode3_berindeks_dulu_urut_indeks_turun_lalu_tak_berindeks_urut_f(): void
    {
        $item = [
            ['domba_id' => 1, 'nilai_f' => 0.0, 'indeks_gabungan' => null],
            ['domba_id' => 2, 'nilai_f' => 0.0625, 'indeks_gabungan' => 0.9],
            ['domba_id' => 3, 'nilai_f' => 0.0, 'indeks_gabungan' => 0.9],
            ['domba_id' => 4, 'nilai_f' => 0.0, 'indeks_gabungan' => 0.95],
            ['domba_id' => 5, 'nilai_f' => 0.0, 'indeks_gabungan' => null],
            ['domba_id' => 6, 'nilai_f' => 0.125, 'indeks_gabungan' => null],
        ];

        $h = RekomendasiRanker::halaman($item, true, null, 10);

        // 4 (0,95) ; seri 0,9 → F naik: 3 lalu 2 ; tanpa indeks: F naik lalu id: 1,5,6
        $this->assertSame([4, 3, 2, 1, 5, 6], array_column($h['items'], 'domba_id'));
    }

    public function test_paginasi_kursor_tanpa_duplikat_dan_tanpa_yang_hilang_lintas_batas_kelompok(): void
    {
        $item = [];
        for ($i = 1; $i <= 25; $i++) {
            $item[] = ['domba_id' => $i, 'nilai_f' => ($i % 4) * 0.03125, 'indeks_gabungan' => $i % 3 === 0 ? null : round(0.5 + ($i % 7) / 20, 4)];
        }

        $semua = array_column(RekomendasiRanker::halaman($item, true, null, 100)['items'], 'domba_id');

        $terkumpul = [];
        $kursor = null;
        $halaman = 0;
        do {
            $h = RekomendasiRanker::halaman($item, true, $kursor, 4);
            array_push($terkumpul, ...array_column($h['items'], 'domba_id'));
            $kursor = $h['terakhir'];
            $halaman++;
        } while ($h['ada_lagi'] && $halaman < 20);

        $this->assertSame($semua, $terkumpul);
        $this->assertCount(25, array_unique($terkumpul));
    }

    public function test_kursor_roundtrip_dan_terikat_konteks(): void
    {
        $kunci = [0, -9000, 625, 42];
        $kursor = RekomendasiRanker::encodeKursor($kunci, 'gabungan|seimbang');

        $this->assertSame($kunci, RekomendasiRanker::decodeKursor($kursor, 'gabungan|seimbang'));

        $this->expectException(InvalidArgumentException::class);
        RekomendasiRanker::decodeKursor($kursor, 'gabungan|konservatif');
    }

    public function test_kursor_sampah_ditolak(): void
    {
        foreach (['!!!', 'e30', base64_encode('{"k":[1,2,3],"c":"x"}'), base64_encode('{"k":["a",2,3,4],"c":"x"}')] as $buruk) {
            try {
                RekomendasiRanker::decodeKursor($buruk, 'x');
                $this->fail("seharusnya ditolak: {$buruk}");
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
