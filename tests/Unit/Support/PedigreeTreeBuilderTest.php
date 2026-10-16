<?php

namespace Tests\Unit\Support;

use App\Enums\ArahPedigree;
use App\Support\PedigreeTreeBuilder;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

/** Murni PHP, tanpa database/Laravel (seperti generator seeder). */
class PedigreeTreeBuilderTest extends TestCase
{
    private function baris(array $peta): array
    {
        $hasil = [];
        foreach ($peta as $id => [$sire, $dam]) {
            $hasil[] = ['id' => $id, 'sire_id' => $sire, 'dam_id' => $dam];
        }

        return $hasil;
    }

    public function test_leluhur_utuh_dalam_batas_kedalaman(): void
    {
        $r = (new PedigreeTreeBuilder)->kerangka(
            $this->baris([1 => [2, 3], 2 => [4, 5], 3 => [null, null], 4 => [null, null], 5 => [null, null]]),
            1, ArahPedigree::Leluhur, 2, 500,
        );

        $this->assertSame(5, $r['jumlah']);
        $this->assertFalse($r['terpotong']);
        $this->assertSame(2, $r['kerangka']['sire']['id']);
        $this->assertSame(4, $r['kerangka']['sire']['sire']['id']);
        $this->assertSame(3, $r['kerangka']['dam']['id']);
        $this->assertNull($r['kerangka']['dam']['sire']);
    }

    public function test_simpul_di_batas_kedalaman_yang_masih_punya_tetua_ditandai_terpotong(): void
    {
        $r = (new PedigreeTreeBuilder)->kerangka(
            $this->baris([1 => [2, 3], 2 => [4, 5], 3 => [null, null], 4 => [null, null], 5 => [null, null]]),
            1, ArahPedigree::Leluhur, 1, 500,
        );

        $this->assertTrue($r['terpotong']);
        $this->assertFalse($r['kerangka']['terpotong']);
        $this->assertTrue($r['kerangka']['sire']['terpotong']);   // 2 punya tetua tak diekspansi
        $this->assertNull($r['kerangka']['sire']['sire']);
        $this->assertFalse($r['kerangka']['dam']['terpotong']);   // 3 memang tanpa tetua
        $this->assertSame(3, $r['jumlah']);
    }

    public function test_pedigree_collapse_individu_sama_muncul_di_dua_cabang(): void
    {
        $r = (new PedigreeTreeBuilder)->kerangka(
            $this->baris([1 => [2, 3], 2 => [4, 5], 3 => [4, 6], 4 => [null, null], 5 => [null, null], 6 => [null, null]]),
            1, ArahPedigree::Leluhur, 2, 500,
        );

        $this->assertSame(4, $r['kerangka']['sire']['sire']['id']);
        $this->assertSame(4, $r['kerangka']['dam']['sire']['id']);
        $this->assertSame(7, $r['jumlah']);              // per kemunculan
        $this->assertCount(6, $r['ids']);                // id unik
    }

    public function test_siklus_data_buruk_tidak_membuat_rekursi_tak_hingga(): void
    {
        $r = (new PedigreeTreeBuilder)->kerangka(
            $this->baris([1 => [2, null], 2 => [1, null]]),
            1, ArahPedigree::Leluhur, 3, 500,
        );

        $this->assertSame(4, $r['jumlah']);
        $this->assertTrue($r['terpotong']);
    }

    public function test_keturunan_anak_dari_dua_cabang_muncul_di_keduanya(): void
    {
        $r = (new PedigreeTreeBuilder)->kerangka(
            $this->baris([1 => [null, null], 2 => [1, null], 3 => [1, null], 4 => [2, 3]]),
            1, ArahPedigree::Keturunan, 2, 500,
        );

        $this->assertSame([2, 3], array_column($r['kerangka']['anak'], 'id'));
        $this->assertSame(4, $r['kerangka']['anak'][0]['anak'][0]['id']);
        $this->assertSame(4, $r['kerangka']['anak'][1]['anak'][0]['id']);
        $this->assertSame(5, $r['jumlah']);
        $this->assertFalse($r['terpotong']);
    }

    public function test_keturunan_terpotong_di_batas_kedalaman(): void
    {
        $r = (new PedigreeTreeBuilder)->kerangka(
            $this->baris([1 => [null, null], 2 => [1, null], 3 => [2, null], 4 => [3, null]]),
            1, ArahPedigree::Keturunan, 2, 500,
        );

        $node3 = $r['kerangka']['anak'][0]['anak'][0];
        $this->assertSame(3, $node3['id']);
        $this->assertTrue($node3['terpotong']);
        $this->assertSame([], $node3['anak']);
        $this->assertTrue($r['terpotong']);
        $this->assertSame(3, $r['jumlah']);
    }

    public function test_daun_sungguhan_tidak_ditandai_terpotong(): void
    {
        $r = (new PedigreeTreeBuilder)->kerangka(
            $this->baris([1 => [null, null], 2 => [1, null]]),
            1, ArahPedigree::Keturunan, 2, 500,
        );

        $this->assertFalse($r['kerangka']['anak'][0]['terpotong']);
        $this->assertFalse($r['terpotong']);
    }

    public function test_batas_simpul_mengisi_level_dangkal_lebih_dulu_dan_menandai_terpotong(): void
    {
        $peta = [1 => [null, null]];
        for ($i = 2; $i <= 11; $i++) {
            $peta[$i] = [1, null];
        }
        $peta[12] = [2, null];   // cucu: tidak boleh masuk sebelum semua anak

        $r = (new PedigreeTreeBuilder)->kerangka($this->baris($peta), 1, ArahPedigree::Keturunan, 3, 4);

        $this->assertSame(4, $r['jumlah']);
        $this->assertTrue($r['terpotong']);
        $this->assertTrue($r['kerangka']['terpotong']);
        $this->assertSame([2, 3, 4], array_column($r['kerangka']['anak'], 'id'));
        $this->assertSame([], $r['kerangka']['anak'][0]['anak']);
    }

    public function test_sire_sama_dengan_dam_tidak_menggandakan_anak(): void
    {
        $r = (new PedigreeTreeBuilder)->kerangka(
            $this->baris([1 => [null, null], 2 => [1, 1]]),
            1, ArahPedigree::Keturunan, 2, 500,
        );

        $this->assertSame(2, $r['jumlah']);
    }

    public function test_lengkapi_membedakan_foundation_dari_data_hilang(): void
    {
        $b = new PedigreeTreeBuilder;
        $r = $b->kerangka(
            $this->baris([1 => [2, 3], 2 => [null, null], 3 => [null, null]]),
            1, ArahPedigree::Leluhur, 2, 500,
        );
        $dasar = ['tag_id' => null, 'nama' => null, 'jenis_kelamin' => 'jantan', 'tanggal_lahir' => '2024-01-01', 'ras' => 'Garut', 'status' => 'aktif', 'status_verifikasi' => 'terverifikasi'];
        $atribut = [
            1 => ['id' => 1, 'sire_id' => 2, 'dam_id' => 3, 'is_foundation_stock' => false] + $dasar,
            2 => ['id' => 2, 'sire_id' => null, 'dam_id' => null, 'is_foundation_stock' => true] + $dasar,
            3 => ['id' => 3, 'sire_id' => null, 'dam_id' => null, 'is_foundation_stock' => false] + $dasar,
        ];

        $pohon = $b->lengkapi($r['kerangka'], $atribut);

        $this->assertSame('lengkap', $pohon['kelengkapan_data']);
        $this->assertSame('foundation', $pohon['sire']['kelengkapan_data']);
        $this->assertSame('tidak_diketahui', $pohon['dam']['kelengkapan_data']);
    }

    public function test_kedalaman_nol_ditolak(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new PedigreeTreeBuilder)->kerangka([], 1, ArahPedigree::Leluhur, 0, 500);
    }
}
