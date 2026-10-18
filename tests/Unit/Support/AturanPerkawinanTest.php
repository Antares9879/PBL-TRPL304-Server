<?php

namespace Tests\Unit\Support;

use App\Enums\KondisiAnak;
use App\Enums\StatusDomba;
use App\Enums\StatusVerifikasi;
use App\Support\AturanPerkawinan;
use PHPUnit\Framework\TestCase;

/** Murni PHP, tanpa database/Laravel. */
class AturanPerkawinanTest extends TestCase
{
    public function test_ras_sama_dipertahankan_tanpa_peduli_huruf_besar_kecil(): void
    {
        $this->assertSame('Garut', AturanPerkawinan::rasAnak('Garut', 'garut'));
        $this->assertSame('Dorper', AturanPerkawinan::rasAnak(' Dorper ', 'Dorper'));
    }

    public function test_ras_berbeda_menjadi_cross(): void
    {
        $this->assertSame('Cross', AturanPerkawinan::rasAnak('Garut', 'Dorper'));
        $this->assertSame('Cross', AturanPerkawinan::rasAnak('Cross', 'Texel'));
    }

    public function test_ras_tidak_diketahui_bukan_cross(): void
    {
        $this->assertNull(AturanPerkawinan::rasAnak(null, 'Garut'));
        $this->assertNull(AturanPerkawinan::rasAnak('Garut', null));
        $this->assertNull(AturanPerkawinan::rasAnak(null, null));
        $this->assertNull(AturanPerkawinan::rasAnak('  ', 'Garut'));
    }

    public function test_status_dan_verifikasi_anak_menurut_kondisi(): void
    {
        $this->assertSame(StatusDomba::Aktif, AturanPerkawinan::statusAnak(KondisiAnak::Hidup));
        $this->assertSame(StatusVerifikasi::Pending, AturanPerkawinan::verifikasiAnak(KondisiAnak::Hidup));
        $this->assertSame(StatusDomba::NonAktif, AturanPerkawinan::statusAnak(KondisiAnak::Mati));
        $this->assertSame(StatusVerifikasi::Terverifikasi, AturanPerkawinan::verifikasiAnak(KondisiAnak::Mati));
    }

    public function test_tanggal_kawin_tidak_boleh_sebelum_lahir_tetua(): void
    {
        $this->assertSame([], AturanPerkawinan::tanggalKawinError('2026-01-10', '2024-01-01', '2023-05-05'));
        $this->assertSame([], AturanPerkawinan::tanggalKawinError('2026-01-10', null, null));
        $this->assertSame([], AturanPerkawinan::tanggalKawinError('2026-01-10', '2026-01-10', null)); // hari yang sama: lolos
        $this->assertSame(['sire_id'], array_keys(AturanPerkawinan::tanggalKawinError('2026-01-10', '2026-02-01', '2023-05-05')));
        $this->assertSame(['sire_id', 'dam_id'], array_keys(AturanPerkawinan::tanggalKawinError('2026-01-10', '2026-02-01', '2026-03-01')));
    }

    public function test_tanggal_kelahiran_tidak_boleh_sebelum_kawin_tanpa_jendela_bunting(): void
    {
        $this->assertNull(AturanPerkawinan::tanggalKelahiranError('2026-01-10', '2026-06-08'));
        $this->assertNull(AturanPerkawinan::tanggalKelahiranError('2026-01-10', '2026-01-10')); // tidak ada penolakan jendela 150 hari
        $this->assertNull(AturanPerkawinan::tanggalKelahiranError('2026-01-10', '2026-01-11'));
        $this->assertNotNull(AturanPerkawinan::tanggalKelahiranError('2026-01-10', '2026-01-09'));
    }

    public function test_indeks_tag_bentrok_tak_peka_huruf_dan_mengabaikan_null(): void
    {
        $tagAnak = [null, 'LHR-001', null, 'Tag-Dup'];

        $this->assertSame([3], AturanPerkawinan::indeksTagBentrok($tagAnak, ['TAG-DUP']));
        $this->assertSame([1, 3], AturanPerkawinan::indeksTagBentrok($tagAnak, ['lhr-001', 'tag-dup']));
        $this->assertSame([], AturanPerkawinan::indeksTagBentrok($tagAnak, []));
        $this->assertSame([], AturanPerkawinan::indeksTagBentrok([null, null], ['X']));
    }

    public function test_indeks_tag_bentrok_memakai_posisi_berurutan_walau_kunci_tidak_berurutan(): void
    {
        $this->assertSame([0, 1], AturanPerkawinan::indeksTagBentrok([5 => 'A', 9 => 'B'], ['a', 'b']));
    }
}
