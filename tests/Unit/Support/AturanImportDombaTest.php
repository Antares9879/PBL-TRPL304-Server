<?php

namespace Tests\Unit\Support;

use App\Support\AturanImportDomba;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

/** Murni PHP, tanpa database/Laravel. */
class AturanImportDombaTest extends TestCase
{
    public function test_header_valid_dengan_urutan_acak_huruf_besar_kecil_dan_bom(): void
    {
        $header = ["\xEF\xBB\xBF Tanggal_Lahir ", 'JENIS_KELAMIN', 'tag_id', 'Kandang'];

        $hasil = AturanImportDomba::validasiHeader($header);

        $this->assertTrue($hasil['ok']);
        $this->assertSame([], $hasil['galat']);
        $this->assertSame([
            'tanggal_lahir' => 0,
            'jenis_kelamin' => 1,
            'tag_id' => 2,
            'kandang' => 3,
        ], $hasil['peta']);
    }

    public function test_header_gagal_bila_kolom_wajib_hilang_kolom_asing_atau_ganda(): void
    {
        $header = ['tag_id', 'TAG_ID', 'kandnag'];

        $hasil = AturanImportDomba::validasiHeader($header);

        $this->assertFalse($hasil['ok']);
        $this->assertContains('Kolom wajib tidak ditemukan: jenis_kelamin', $hasil['galat']);
        $this->assertContains('Kolom wajib tidak ditemukan: tanggal_lahir', $hasil['galat']);
        $this->assertContains('Kolom tidak dikenal: kandnag', $hasil['galat']);
        $this->assertContains('Kolom ganda ditemukan: tag_id', $hasil['galat']);
    }

    public function test_parse_tanggal_lahir_valid_berbagai_format(): void
    {
        $batas = new DateTimeImmutable('2025-05-10');

        $iso = AturanImportDomba::parseTanggalLahir('2025-01-15', $batas);
        $this->assertTrue($iso['ok']);
        $this->assertSame('2025-01-15', $iso['nilai']);

        $dmy = AturanImportDomba::parseTanggalLahir('13/01/2025', $batas);
        $this->assertTrue($dmy['ok']);
        $this->assertSame('2025-01-13', $dmy['nilai']);

        $dmySatuDigit = AturanImportDomba::parseTanggalLahir('5/2/2025', $batas);
        $this->assertTrue($dmySatuDigit['ok']);
        $this->assertSame('2025-02-05', $dmySatuDigit['nilai']);

        $excelDate = AturanImportDomba::parseTanggalLahir(new DateTimeImmutable('2025-05-10'), $batas);
        $this->assertTrue($excelDate['ok']);
        $this->assertSame('2025-05-10', $excelDate['nilai']);
    }

    public function test_parse_tanggal_lahir_menolak_format_invalid_dan_tanpa_regresi_1970(): void
    {
        $batas = new DateTimeImmutable('2025-05-10');

        // 13/01/2025 valid (dd/mm/yyyy), tetapi 01/13/2025 (mm/dd/yyyy) harus ditolak
        $mmDdYyyy = AturanImportDomba::parseTanggalLahir('01/13/2025', $batas);
        $this->assertFalse($mmDdYyyy['ok']);
        $this->assertSame('tanggal_lahir harus berformat YYYY-MM-DD atau dd/mm/yyyy', $mmDdYyyy['galat']);

        // 31/02/2025 invalid
        $feb31 = AturanImportDomba::parseTanggalLahir('31/02/2025', $batas);
        $this->assertFalse($feb31['ok']);

        // Angka mentah / teks bebas tidak boleh jadi 1970-01-01
        $teksBebas = AturanImportDomba::parseTanggalLahir('kemarin', $batas);
        $this->assertFalse($teksBebas['ok']);
        $this->assertNull($teksBebas['nilai']);

        $angka = AturanImportDomba::parseTanggalLahir(45000, $batas);
        $this->assertFalse($angka['ok']);

        // Melebihi besok ditolak
        $masaDepan = AturanImportDomba::parseTanggalLahir('2025-05-11', $batas);
        $this->assertFalse($masaDepan['ok']);
        $this->assertSame('tanggal_lahir tidak boleh lebih dari besok', $masaDepan['galat']);
    }

    public function test_parse_jenis_kelamin_status_dan_boolean_variasi(): void
    {
        $this->assertSame('jantan', AturanImportDomba::parseJenisKelamin(' JANTAN '));
        $this->assertSame('betina', AturanImportDomba::parseJenisKelamin('Betina'));
        $this->assertNull(AturanImportDomba::parseJenisKelamin('pria'));

        $this->assertSame('aktif', AturanImportDomba::parseStatus(''));
        $this->assertSame('aktif', AturanImportDomba::parseStatus(null));
        $this->assertSame('breeding_stock', AturanImportDomba::parseStatus('Breeding Stock'));
        $this->assertSame('non_aktif', AturanImportDomba::parseStatus('non-aktif'));
        $this->assertNull(AturanImportDomba::parseStatus('mati'));

        $this->assertFalse(AturanImportDomba::parseBooleanFoundation(null));
        $this->assertFalse(AturanImportDomba::parseBooleanFoundation(''));
        foreach (['ya', 'IYA', 'y', 'true', '1', 1, true] as $ya) {
            $this->assertTrue(AturanImportDomba::parseBooleanFoundation($ya));
        }
        foreach (['tidak', 'N', 'false', '0', 0, false] as $tidak) {
            $this->assertFalse(AturanImportDomba::parseBooleanFoundation($tidak));
        }
        $this->assertNull(AturanImportDomba::parseBooleanFoundation('mungkin'));
    }

    public function test_tag_id_numerik_dikonversi_tanpa_titik_nol(): void
    {
        $batas = new DateTimeImmutable('2025-05-10');

        $hasil = AturanImportDomba::validasiBaris([
            'tag_id' => 10025.0,
            'jenis_kelamin' => 'jantan',
            'tanggal_lahir' => '2024-01-01',
        ], $batas);

        $this->assertTrue($hasil['ok']);
        $this->assertSame('10025', $hasil['data']['tag_id']);
    }

    public function test_foundation_dengan_tetua_menghasilkan_galat(): void
    {
        $batas = new DateTimeImmutable('2025-05-10');

        $hasil = AturanImportDomba::validasiBaris([
            'tag_id' => 'D-01',
            'jenis_kelamin' => 'betina',
            'tanggal_lahir' => '2024-01-01',
            'sire_tag_id' => 'D-00',
            'is_foundation_stock' => 'ya',
        ], $batas);

        $this->assertFalse($hasil['ok']);
        $this->assertSame('is_foundation_stock', $hasil['kolom']);
    }

    public function test_tag_id_lebih_dari_50_karakter_ditolak(): void
    {
        $batas = new DateTimeImmutable('2025-05-10');

        $hasil = AturanImportDomba::validasiBaris([
            'tag_id' => str_repeat('A', 51),
            'jenis_kelamin' => 'jantan',
            'tanggal_lahir' => '2024-01-01',
        ], $batas);

        $this->assertFalse($hasil['ok']);
        $this->assertSame('tag_id', $hasil['kolom']);
    }
}
