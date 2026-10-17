<?php

namespace Tests\Unit\Support;

use App\Enums\LabelRisiko;
use App\Enums\TingkatKepercayaan;
use App\Support\KekerabatanCalculator;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

/** Murni PHP, tanpa database/Laravel. Kasus F buku teks + kasus leluhur inbred (a(X,X) = 1 + F). */
class KekerabatanCalculatorTest extends TestCase
{
    /** @param array<int,array{0:?int,1:?int,2?:bool}> $peta id => [sire, dam, foundation] */
    private function kalkulator(array $peta, bool $acak = false): KekerabatanCalculator
    {
        $baris = [];
        foreach ($peta as $id => $t) {
            $baris[] = ['id' => $id, 'sire_id' => $t[0], 'dam_id' => $t[1], 'is_foundation_stock' => $t[2] ?? false];
        }
        if ($acak) {
            mt_srand(7);
            shuffle($baris);
        }

        return new KekerabatanCalculator($baris);
    }

    public function test_saudara_kandung_0_25(): void
    {
        // S=1, D=2 pendiri; A=3 (jantan), B=4 (betina) anak penuh
        $k = $this->kalkulator([1 => [null, null, true], 2 => [null, null, true], 3 => [1, 2], 4 => [1, 2]]);

        $this->assertSame(0.25, $k->nilaiF(3, 4));
    }

    public function test_induk_kali_anak_0_25(): void
    {
        $k = $this->kalkulator([1 => [null, null, true], 2 => [null, null, true], 3 => [1, 2]]);

        $this->assertSame(0.25, $k->nilaiF(1, 3)); // ayah × anak betina/anak
        $this->assertSame(0.25, $k->nilaiF(2, 3));
    }

    public function test_saudara_tiri_0_125(): void
    {
        // satu ayah (1), dua induk berbeda (2,3)
        $k = $this->kalkulator([1 => [null, null, true], 2 => [null, null, true], 3 => [null, null, true], 4 => [1, 2], 5 => [1, 3]]);

        $this->assertSame(0.125, $k->nilaiF(4, 5));
    }

    public function test_sepupu_pertama_0_0625(): void
    {
        // kakek 1 + nenek 2 → anak 3, 4 (ayah/ibu sepupu tak berkerabat dengan pasangannya: 5, 6)
        $k = $this->kalkulator([
            1 => [null, null, true], 2 => [null, null, true], 5 => [null, null, true], 6 => [null, null, true],
            3 => [1, 2], 4 => [1, 2],
            7 => [3, 5], 8 => [6, 4],
        ]);

        $this->assertSame(0.0625, $k->nilaiF(7, 8));
    }

    public function test_tanpa_kekerabatan_nol(): void
    {
        $k = $this->kalkulator([1 => [null, null, true], 2 => [null, null, true]]);

        $this->assertSame(0.0, $k->nilaiF(1, 2));
    }

    public function test_leluhur_inbred_memakai_diagonal_1_tambah_f(): void
    {
        // Bagian 9: A,B anak penuh (S,D); C = anak (A,B) → F(C)=0,25; keturunan C × A → F = 0,375
        $k = $this->kalkulator([1 => [null, null, true], 2 => [null, null, true], 3 => [1, 2], 4 => [1, 2], 5 => [3, 4]]);

        $this->assertSame(0.25, $k->inbreeding(5));
        $this->assertSame(1.25, $k->kekerabatan(5, 5));
        $this->assertSame(0.75, $k->kekerabatan(5, 3));
        $this->assertSame(0.375, $k->nilaiF(3, 5));
    }

    public function test_urutan_masukan_diacak_hasil_sama_dan_id_bukan_urutan_topologis(): void
    {
        // anak (id 1) memiliki tetua ber-id LEBIH BESAR (bulk import menyisipkan anak sebelum induk)
        $peta = [9 => [null, null, true], 8 => [null, null, true], 1 => [9, 8], 2 => [9, 8]];

        $this->assertSame(0.25, $this->kalkulator($peta)->nilaiF(1, 2));
        $this->assertSame(0.25, $this->kalkulator($peta, acak: true)->nilaiF(1, 2));
    }

    public function test_siklus_tidak_membuat_loop_dan_kepercayaan_nol(): void
    {
        $k = $this->kalkulator([1 => [2, null], 2 => [1, null], 3 => [null, null, true], 4 => [3, null]]);

        $this->assertTrue($k->punyaSiklus(1));
        $this->assertTrue($k->punyaSiklus(2));
        $this->assertFalse($k->punyaSiklus(3));
        $this->assertSame(0.0, $k->kepercayaan(1));
        $this->assertSame(0.0, $k->nilaiF(1, 3));
    }

    public function test_tetua_menunjuk_diri_sendiri_dianggap_siklus(): void
    {
        $k = $this->kalkulator([1 => [1, null], 2 => [null, null, true]]);

        $this->assertTrue($k->punyaSiklus(1));
        $this->assertSame(0.0, $k->nilaiF(1, 2));
    }

    public function test_tetua_yang_tidak_ada_di_data_dianggap_null(): void
    {
        $k = $this->kalkulator([1 => [999, null], 2 => [null, null, true]]);

        $this->assertSame(0.0, $k->nilaiF(1, 2));
        $this->assertLessThan(0.9, $k->kepercayaan(1));
    }

    public function test_foundation_kepercayaan_tinggi_data_hilang_tidak_tinggi(): void
    {
        $k = $this->kalkulator([1 => [null, null, true], 2 => [null, null, false], 3 => [1, 1], 4 => [2, 2]]);

        $this->assertSame(1.0, $k->kepercayaan(1));
        $this->assertSame(TingkatKepercayaan::Tinggi, $k->kepercayaanPasangan(1, 3));
        // 2 tanpa tetua & tanpa flag → 0 slot diketahui
        $this->assertSame(0.0, $k->kepercayaan(2));
        $this->assertSame(TingkatKepercayaan::Rendah, $k->kepercayaanPasangan(1, 2));
        $this->assertNotSame(TingkatKepercayaan::Tinggi, $k->kepercayaanPasangan(3, 4));
    }

    public function test_kepercayaan_pecahan_slot_14_dan_ambang(): void
    {
        // 5: kedua tetua (3,4) tercatat; 3 punya kedua tetua foundation; 4 punya tetua NULL tanpa flag
        $k = $this->kalkulator([
            1 => [null, null, true], 2 => [null, null, true],
            3 => [1, 2], 4 => [null, null], 5 => [3, 4],
        ]);

        // slot: 3,4 (2) + tetua 3 → 1,2 (2) + sub-slot 1,2 foundation (4) = 8 diketahui dari 14
        $this->assertEqualsWithDelta(8 / 14, $k->kepercayaan(5), 1e-12);
        $this->assertSame(TingkatKepercayaan::Sedang, $k->tingkat($k->kepercayaan(5)));
        $this->assertSame(TingkatKepercayaan::Tinggi, $k->tingkat(0.9));
        $this->assertSame(TingkatKepercayaan::Rendah, $k->tingkat(0.49));
    }

    public function test_label_batas_pada_nilai_dibulatkan(): void
    {
        $this->assertSame(LabelRisiko::Aman, KekerabatanCalculator::label(0.0));
        $this->assertSame(LabelRisiko::Aman, KekerabatanCalculator::label(0.03124));
        $this->assertSame(LabelRisiko::Waspada, KekerabatanCalculator::label(0.03125));
        $this->assertSame(LabelRisiko::Waspada, KekerabatanCalculator::label(0.0625)); // sepupu pertama
        $this->assertSame(LabelRisiko::Berisiko, KekerabatanCalculator::label(0.06251));
        $this->assertSame(LabelRisiko::Berisiko, KekerabatanCalculator::label(0.125));
    }

    public function test_pasangan_sama_dan_id_tak_dikenal_ditolak(): void
    {
        $k = $this->kalkulator([1 => [null, null, true]]);

        $this->expectException(InvalidArgumentException::class);
        $k->nilaiF(1, 1);
    }

    public function test_id_tak_dikenal_ditolak(): void
    {
        $k = $this->kalkulator([1 => [null, null, true]]);

        $this->expectException(InvalidArgumentException::class);
        $k->nilaiF(1, 42);
    }
}
