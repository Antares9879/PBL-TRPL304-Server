<?php

namespace Tests\Unit\Support;

use App\Support\PerencanaImportDomba;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

/** Murni PHP, tanpa database/Laravel. */
class PerencanaImportDombaTest extends TestCase
{
    private DateTimeImmutable $batas;

    protected function setUp(): void
    {
        parent::setUp();
        $this->batas = new DateTimeImmutable('2025-12-31');
    }

    public function test_tetua_di_file_muncul_setelah_anak_menghasilkan_level_benar(): void
    {
        $baris = [
            $this->baris(2, ['tag_id' => 'CUCU', 'jenis_kelamin' => 'betina', 'sire_tag_id' => 'ANAK']),
            $this->baris(3, ['tag_id' => 'ANAK', 'jenis_kelamin' => 'jantan', 'sire_tag_id' => 'KAKEK']),
            $this->baris(4, ['tag_id' => 'KAKEK', 'jenis_kelamin' => 'jantan', 'is_foundation_stock' => 'ya']),
        ];

        $hasil = PerencanaImportDomba::rencanakan($baris, [], [], $this->batas);

        $this->assertSame([], $hasil['ditolak']);
        $this->assertCount(3, $hasil['diterima']);
        $this->assertSame(['KAKEK', 'ANAK', 'CUCU'], array_map(fn ($i) => $i['data']['tag_id'], $hasil['diterima']));
        $this->assertSame([0, 1, 2], array_map(fn ($i) => $i['level'], $hasil['diterima']));
    }

    public function test_duplikat_dalam_file_dan_sudah_ada_di_db(): void
    {
        $baris = [
            $this->baris(2, ['tag_id' => 'D-01', 'jenis_kelamin' => 'jantan']),
            $this->baris(3, ['tag_id' => 'd-01', 'jenis_kelamin' => 'betina']),
            $this->baris(4, ['tag_id' => 'D-DB', 'jenis_kelamin' => 'betina']),
        ];

        $hasil = PerencanaImportDomba::rencanakan($baris, ['d-db' => true], [], $this->batas);

        $this->assertCount(1, $hasil['diterima']);
        $this->assertSame('D-01', $hasil['diterima'][0]['data']['tag_id']);

        $this->assertCount(2, $hasil['ditolak']);
        $this->assertSame(3, $hasil['ditolak'][0]['baris']);
        $this->assertSame('tag_id duplikat dengan baris 2', $hasil['ditolak'][0]['alasan']);
        $this->assertSame(4, $hasil['ditolak'][1]['baris']);
        $this->assertSame('tag_id sudah terdaftar', $hasil['ditolak'][1]['alasan']);
    }

    public function test_tetua_dari_db_dan_tetua_tidak_ditemukan_dan_salah_kelamin(): void
    {
        $baris = [
            $this->baris(2, ['tag_id' => 'VALID', 'jenis_kelamin' => 'betina', 'sire_tag_id' => 'SIRE-DB', 'dam_tag_id' => 'DAM-DB']),
            $this->baris(3, ['tag_id' => 'NO-PARENT', 'jenis_kelamin' => 'jantan', 'sire_tag_id' => 'GA-ADA']),
            $this->baris(4, ['tag_id' => 'SIRE-SALAH', 'jenis_kelamin' => 'jantan', 'sire_tag_id' => 'DAM-DB']),
            $this->baris(5, ['tag_id' => 'DAM-SALAH', 'jenis_kelamin' => 'betina', 'dam_tag_id' => 'SIRE-DB']),
        ];

        $tetuaDb = [
            'sire-db' => ['id' => 10, 'jenis_kelamin' => 'jantan'],
            'dam-db' => ['id' => 11, 'jenis_kelamin' => 'betina'],
        ];

        $hasil = PerencanaImportDomba::rencanakan($baris, [], $tetuaDb, $this->batas);

        $this->assertCount(1, $hasil['diterima']);
        $this->assertSame('VALID', $hasil['diterima'][0]['data']['tag_id']);
        $this->assertSame(0, $hasil['diterima'][0]['level']);

        $this->assertCount(3, $hasil['ditolak']);
        $this->assertSame(3, $hasil['ditolak'][0]['baris']);
        $this->assertSame("tetua 'GA-ADA' tidak ditemukan", $hasil['ditolak'][0]['alasan']);
        $this->assertSame(4, $hasil['ditolak'][1]['baris']);
        $this->assertSame('sire_tag_id', $hasil['ditolak'][1]['kolom']);
        $this->assertSame(5, $hasil['ditolak'][2]['baris']);
        $this->assertSame('dam_tag_id', $hasil['ditolak'][2]['kolom']);
    }

    public function test_merujuk_diri_sendiri_ditolak(): void
    {
        $baris = [
            $this->baris(2, ['tag_id' => 'SELF-1', 'jenis_kelamin' => 'jantan', 'sire_tag_id' => 'self-1']),
        ];

        $hasil = PerencanaImportDomba::rencanakan($baris, [], [], $this->batas);

        $this->assertSame([], $hasil['diterima']);
        $this->assertCount(1, $hasil['ditolak']);
        $this->assertSame('sire_tag_id', $hasil['ditolak'][0]['kolom']);
    }

    public function test_siklus_2_dan_3_simpul_ditolak(): void
    {
        $baris = [
            // Siklus 2 simpul: A <-> B
            $this->baris(2, ['tag_id' => 'A', 'jenis_kelamin' => 'jantan', 'sire_tag_id' => 'B']),
            $this->baris(3, ['tag_id' => 'B', 'jenis_kelamin' => 'jantan', 'sire_tag_id' => 'A']),
            // Siklus 3 simpul: X -> Y -> Z -> X
            $this->baris(4, ['tag_id' => 'X', 'jenis_kelamin' => 'betina', 'dam_tag_id' => 'Y']),
            $this->baris(5, ['tag_id' => 'Y', 'jenis_kelamin' => 'betina', 'dam_tag_id' => 'Z']),
            $this->baris(6, ['tag_id' => 'Z', 'jenis_kelamin' => 'betina', 'dam_tag_id' => 'X']),
        ];

        $hasil = PerencanaImportDomba::rencanakan($baris, [], [], $this->batas);

        $this->assertSame([], $hasil['diterima']);
        $this->assertCount(5, $hasil['ditolak']);
        foreach ($hasil['ditolak'] as $item) {
            $this->assertSame('siklus silsilah', $item['alasan']);
        }
    }

    public function test_propagasi_penolakan_berantai(): void
    {
        $baris = [
            $this->baris(2, ['tag_id' => 'CUCU', 'jenis_kelamin' => 'betina', 'sire_tag_id' => 'ANAK']),
            $this->baris(3, ['tag_id' => 'ANAK', 'jenis_kelamin' => 'jantan', 'sire_tag_id' => 'KAKEK']),
            $this->baris(4, ['tag_id' => 'KAKEK', 'jenis_kelamin' => 'jantan', 'tanggal_lahir' => 'invalid']),
        ];

        $hasil = PerencanaImportDomba::rencanakan($baris, [], [], $this->batas);

        $this->assertSame([], $hasil['diterima']);
        $this->assertCount(3, $hasil['ditolak']);
        $this->assertSame("tetua 'ANAK' (baris 3) ditolak", $hasil['ditolak'][0]['alasan']);
        $this->assertSame("tetua 'KAKEK' (baris 4) ditolak", $hasil['ditolak'][1]['alasan']);
        $this->assertSame('tanggal_lahir', $hasil['ditolak'][2]['kolom']);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array{baris: int, data: array<string, mixed>}
     */
    private function baris(int $nomor, array $overrides): array
    {
        return [
            'baris' => $nomor,
            'data' => array_merge([
                'tag_id' => 'T-'.$nomor,
                'nama' => null,
                'jenis_kelamin' => 'jantan',
                'tanggal_lahir' => '2024-01-01',
                'ras' => null,
                'kandang' => null,
                'status' => null,
                'sire_tag_id' => null,
                'dam_tag_id' => null,
                'is_foundation_stock' => null,
            ], $overrides),
        ];
    }
}
