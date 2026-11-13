<?php

namespace Tests\Unit\Support;

use App\Support\AturanUser;
use PHPUnit\Framework\TestCase;

/** Murni PHP, tanpa database/Laravel. */
class AturanUserTest extends TestCase
{
    public function test_email_dinormalisasi_trim_dan_huruf_kecil(): void
    {
        $this->assertSame('budi@x.test', AturanUser::normalisasiEmail("  Budi@X.TEST \n"));
    }

    public function test_batas_password_dihitung_dalam_byte_bukan_karakter(): void
    {
        $this->assertFalse(AturanUser::passwordTerlaluPanjang(str_repeat('a', 72)));
        $this->assertTrue(AturanUser::passwordTerlaluPanjang(str_repeat('a', 73)));
        // 36 karakter "é" = 72 byte (lolos), 37 = 74 byte (ditolak) walau jauh di bawah 72 karakter
        $this->assertFalse(AturanUser::passwordTerlaluPanjang(str_repeat('é', 36)));
        $this->assertTrue(AturanUser::passwordTerlaluPanjang(str_repeat('é', 37)));
    }

    public function test_escape_like_menetralkan_wildcard_dan_backslash(): void
    {
        $this->assertSame('a\\%b\\_c\\\\d', AturanUser::escapeLike('a%b_c\\d'));
        $this->assertSame('budi', AturanUser::escapeLike('budi'));
    }

    public function test_selisih_hanya_kolom_yang_benar_benar_berubah(): void
    {
        $sebelum = ['nama' => 'A', 'email' => 'a@x.test', 'kandang_tugas' => null, 'role' => 'admin', 'status' => 'aktif'];
        $sesudah = ['nama' => 'A', 'email' => 'b@x.test', 'kandang_tugas' => null, 'role' => 'admin', 'status' => 'aktif'];

        $this->assertSame(['email' => ['a@x.test', 'b@x.test']], AturanUser::selisih($sebelum, $sesudah));
        $this->assertSame([], AturanUser::selisih($sebelum, $sebelum));
        // null → '' dianggap berubah (ketat); request sudah mengubah '' menjadi null lebih dulu
        $this->assertSame(['kandang_tugas' => [null, 'X']], AturanUser::selisih($sebelum, ['kandang_tugas' => 'X']));
    }

    public function test_mengurangi_admin_aktif(): void
    {
        $admin = ['role' => 'admin', 'status' => 'aktif'];

        $this->assertTrue(AturanUser::mengurangiAdminAktif($admin, ['role' => 'admin', 'status' => 'non_aktif']));
        $this->assertTrue(AturanUser::mengurangiAdminAktif($admin, ['role' => 'peternak', 'status' => 'aktif']));
        $this->assertFalse(AturanUser::mengurangiAdminAktif($admin, $admin));
        $this->assertFalse(AturanUser::mengurangiAdminAktif(['role' => 'peternak', 'status' => 'aktif'], ['role' => 'peternak', 'status' => 'non_aktif']));
        $this->assertFalse(AturanUser::mengurangiAdminAktif(['role' => 'admin', 'status' => 'non_aktif'], ['role' => 'peternak', 'status' => 'non_aktif']));
        $this->assertFalse(AturanUser::mengurangiAdminAktif(['role' => 'peternak', 'status' => 'aktif'], $admin));
    }

    public function test_galat_diri_sendiri(): void
    {
        $admin = ['role' => 'admin', 'status' => 'aktif'];

        $this->assertSame(['status'], array_keys(AturanUser::galatDiriSendiri($admin, ['role' => 'admin', 'status' => 'non_aktif'])));
        $this->assertSame(['role'], array_keys(AturanUser::galatDiriSendiri($admin, ['role' => 'peternak', 'status' => 'aktif'])));
        $this->assertSame(['status', 'role'], array_keys(AturanUser::galatDiriSendiri($admin, ['role' => 'peternak', 'status' => 'non_aktif'])));
        $this->assertSame([], AturanUser::galatDiriSendiri($admin, $admin));
        $this->assertSame([], AturanUser::galatDiriSendiri(['role' => 'peternak', 'status' => 'aktif'], ['role' => 'admin', 'status' => 'aktif']));
    }

    public function test_aksi_audit(): void
    {
        $this->assertSame(['update'], AturanUser::aksiAudit(['nama' => ['a', 'b']]));
        $this->assertSame(['ubah_role'], AturanUser::aksiAudit(['role' => ['peternak', 'admin']]));
        $this->assertSame(['deactivate'], AturanUser::aksiAudit(['status' => ['aktif', 'non_aktif']]));
        $this->assertSame(['activate'], AturanUser::aksiAudit(['status' => ['non_aktif', 'aktif']]));
        $this->assertSame(['update', 'ubah_role', 'deactivate'], AturanUser::aksiAudit([
            'email' => ['a', 'b'], 'role' => ['admin', 'peternak'], 'status' => ['aktif', 'non_aktif'],
        ]));
        $this->assertSame([], AturanUser::aksiAudit([]));
    }
}
