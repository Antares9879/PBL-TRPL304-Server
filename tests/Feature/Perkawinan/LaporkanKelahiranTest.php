<?php

namespace Tests\Feature\Perkawinan;

use App\Exceptions\KelahiranSudahDilaporkanException;
use App\Models\Domba;
use App\Models\PerformaDomba;
use App\Models\RiwayatPerkawinan;
use App\Models\User;
use App\Services\PerkawinanService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * POST /perkawinan/{perkawinan}/laporkan-kelahiran — bukti COMMIT/ROLLBACK (Keamanan Basis Data poin 13–14),
 * locking (poin 15) dan audit (poin 16).
 * WAJIB dijalankan terhadap MySQL uji (mysql_test). BELUM PERNAH DIJALANKAN (ditulis tanpa Laravel/MySQL di sandbox).
 */
class LaporkanKelahiranTest extends TestCase
{
    use RefreshDatabase;

    private function masuk(bool $admin = false): User
    {
        $user = $admin ? User::factory()->admin()->create() : User::factory()->peternak()->create();
        Sanctum::actingAs($user);

        return $user;
    }

    private function riwayat(array $override = []): RiwayatPerkawinan
    {
        return RiwayatPerkawinan::factory()
            ->state(['tanggal_kawin' => now()->subDays(150)->format('Y-m-d')])
            ->create($override);
    }

    private function url(RiwayatPerkawinan|int|string $r): string
    {
        return '/api/v1/perkawinan/'.($r instanceof RiwayatPerkawinan ? $r->id : $r).'/laporkan-kelahiran';
    }

    private function anak(string $sex = 'jantan', string $kondisi = 'hidup', ?float $bobot = 3.2, ?string $tag = null): array
    {
        $a = ['jenis_kelamin' => $sex, 'kondisi' => $kondisi, 'bobot_lahir' => $bobot];
        if ($tag !== null) {
            $a['tag_id'] = $tag;
        }

        return $a;
    }

    private function payload(array $override = []): array
    {
        return array_merge([
            'tanggal_kelahiran' => now()->subDays(2)->format('Y-m-d'),
            'kondisi_induk' => 'baik',
            'anak' => [$this->anak()],
        ], $override);
    }

    // ------------------------------------------------------------ COMMIT

    public function test_commit_tiga_anak_kembar_tersimpan_sekaligus_dengan_performa_awal_dan_audit(): void
    {
        $pelapor = $this->masuk();
        $r = $this->riwayat();

        $res = $this->postJson($this->url($r), $this->payload(['anak' => [
            $this->anak('jantan', 'hidup', 3.2),
            $this->anak('betina', 'hidup', 2.9),
            $this->anak('jantan', 'hidup', 3.0),
        ]]))
            ->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonCount(3, 'data.anak_tercatat')
            ->assertJsonPath('data.anak_tercatat.0.status_verifikasi', 'pending')
            ->assertJsonPath('data.anak_tercatat.0.status', 'aktif')
            ->assertJsonPath('data.anak_tercatat.0.kondisi', 'hidup')
            ->assertJsonPath('data.anak_tercatat.0.tag_id', null)
            ->assertJsonPath('data.anak_tercatat.1.jenis_kelamin', 'betina')
            ->assertJsonPath('data.anak_tercatat.1.bobot_lahir', 2.9);

        $anak = Domba::query()->where('riwayat_perkawinan_id', $r->id)->orderBy('id')->get();
        $this->assertCount(3, $anak);
        $this->assertSame(array_column($res->json('data.anak_tercatat'), 'id'), $anak->pluck('id')->all());
        foreach ($anak as $d) {
            $this->assertSame($r->sire_id, $d->sire_id);
            $this->assertSame($r->dam_id, $d->dam_id);
            $this->assertSame('kelahiran_tercatat', $d->sumber_entri->value);
            $this->assertSame('pending', $d->status_verifikasi->value);
            $this->assertSame('aktif', $d->status->value);
            $this->assertNull($d->tag_id);
            $this->assertFalse($d->is_foundation_stock);
            $this->assertSame(now()->subDays(2)->format('Y-m-d'), $d->tanggal_lahir->format('Y-m-d'));
        }

        $performa = PerformaDomba::query()->whereIn('domba_id', $anak->pluck('id'))->get();
        $this->assertCount(3, $performa);
        foreach ($performa as $p) {
            $this->assertNull($p->client_uuid);
            $this->assertSame($pelapor->id, $p->dicatat_oleh);
            $this->assertSame(now()->subDays(2)->format('Y-m-d'), $p->tanggal_catat->format('Y-m-d'));
        }

        $this->assertDatabaseHas('riwayat_perkawinan', [
            'id' => $r->id, 'kondisi_induk' => 'baik', 'dilaporkan_oleh' => $pelapor->id,
            'tanggal_kelahiran' => now()->subDays(2)->format('Y-m-d'),
        ]);
        $this->assertDatabaseHas('audit_log', [
            'action' => 'laporkan_kelahiran', 'object_table' => 'riwayat_perkawinan', 'object_id' => $r->id,
            'actor_user_id' => $pelapor->id, 'result' => 'success',
        ]);
    }

    public function test_anak_mati_non_aktif_terverifikasi_tanpa_tag_dan_performa_hanya_bila_ada_bobot(): void
    {
        $this->masuk();
        $r = $this->riwayat();

        $res = $this->postJson($this->url($r), $this->payload(['anak' => [
            $this->anak('jantan', 'hidup', 3.0),
            $this->anak('betina', 'mati', null),
            $this->anak('betina', 'mati', 1.4),
        ]]))->assertCreated();

        $res->assertJsonPath('data.anak_tercatat.1.status', 'non_aktif')
            ->assertJsonPath('data.anak_tercatat.1.status_verifikasi', 'terverifikasi')
            ->assertJsonPath('data.anak_tercatat.1.kondisi', 'mati');

        $matiTanpaBobot = $res->json('data.anak_tercatat.1.id');
        $matiDenganBobot = $res->json('data.anak_tercatat.2.id');
        $this->assertSame(0, PerformaDomba::query()->where('domba_id', $matiTanpaBobot)->count());
        $this->assertSame(1, PerformaDomba::query()->where('domba_id', $matiDenganBobot)->count());
        $this->assertDatabaseHas('domba', ['id' => $matiTanpaBobot, 'status' => 'non_aktif', 'status_verifikasi' => 'terverifikasi', 'tag_id' => null]);
        // anak mati tetap dihitung sebagai bagian litter (dasar jumlah_anak_per_kelahiran, Modul 7)
        $this->assertSame(3, Domba::query()->where('riwayat_perkawinan_id', $r->id)->count());
    }

    public function test_ras_dan_kandang_anak_diturunkan_dari_tetua(): void
    {
        $this->masuk();
        $beda = RiwayatPerkawinan::factory()
            ->state(['tanggal_kawin' => now()->subDays(150)->format('Y-m-d')])
            ->for(Domba::factory()->jantan()->state(['ras' => 'Garut']), 'sire')
            ->for(Domba::factory()->betina()->state(['ras' => 'Dorper', 'kandang' => 'Kandang C']), 'dam')
            ->create();
        $sama = RiwayatPerkawinan::factory()
            ->state(['tanggal_kawin' => now()->subDays(150)->format('Y-m-d')])
            ->for(Domba::factory()->jantan()->state(['ras' => 'Garut']), 'sire')
            ->for(Domba::factory()->betina()->state(['ras' => 'Garut']), 'dam')
            ->create();
        $takDiketahui = RiwayatPerkawinan::factory()
            ->state(['tanggal_kawin' => now()->subDays(150)->format('Y-m-d')])
            ->for(Domba::factory()->jantan()->state(['ras' => null]), 'sire')
            ->for(Domba::factory()->betina()->state(['ras' => 'Garut']), 'dam')
            ->create();

        $idBeda = $this->postJson($this->url($beda), $this->payload())->assertCreated()->json('data.anak_tercatat.0.id');
        $idSama = $this->postJson($this->url($sama), $this->payload())->assertCreated()->json('data.anak_tercatat.0.id');
        $idNull = $this->postJson($this->url($takDiketahui), $this->payload())->assertCreated()->json('data.anak_tercatat.0.id');

        $this->assertDatabaseHas('domba', ['id' => $idBeda, 'ras' => 'Cross', 'kandang' => 'Kandang C']);
        $this->assertDatabaseHas('domba', ['id' => $idSama, 'ras' => 'Garut']);
        $this->assertDatabaseHas('domba', ['id' => $idNull, 'ras' => null]);
    }

    public function test_tag_id_opsional_diterima_untuk_anak_hidup(): void
    {
        $this->masuk();
        $r = $this->riwayat();

        $this->postJson($this->url($r), $this->payload(['anak' => [
            $this->anak('jantan', 'hidup', 3.0, 'LHR-001'),
            $this->anak('betina', 'hidup', 2.8),
        ]]))->assertCreated()->assertJsonPath('data.anak_tercatat.0.tag_id', 'LHR-001');

        $this->assertDatabaseHas('domba', ['tag_id' => 'LHR-001', 'riwayat_perkawinan_id' => $r->id]);
    }

    public function test_atribut_terlarang_dari_request_diabaikan(): void
    {
        $pelapor = $this->masuk();
        $r = $this->riwayat();
        $lain = User::factory()->create();

        $anak = $this->anak() + [
            'sire_id' => 999999, 'dam_id' => 999999, 'status' => 'breeding_stock', 'status_verifikasi' => 'terverifikasi',
            'sumber_entri' => 'admin', 'riwayat_perkawinan_id' => 999999, 'is_foundation_stock' => true, 'dicatat_oleh' => $lain->id,
        ];
        $res = $this->postJson($this->url($r), $this->payload(['anak' => [$anak], 'dilaporkan_oleh' => $lain->id]))->assertCreated();

        $id = $res->json('data.anak_tercatat.0.id');
        $this->assertDatabaseHas('domba', [
            'id' => $id, 'sire_id' => $r->sire_id, 'dam_id' => $r->dam_id, 'status' => 'aktif', 'status_verifikasi' => 'pending',
            'sumber_entri' => 'kelahiran_tercatat', 'riwayat_perkawinan_id' => $r->id, 'is_foundation_stock' => false,
        ]);
        $this->assertDatabaseHas('performa_domba', ['domba_id' => $id, 'dicatat_oleh' => $pelapor->id]);
        $this->assertDatabaseHas('riwayat_perkawinan', ['id' => $r->id, 'dilaporkan_oleh' => $pelapor->id]);
    }

    public function test_induk_yang_sudah_dinonaktifkan_tetap_boleh_dilaporkan_melahirkan(): void
    {
        $this->masuk();
        $r = $this->riwayat();
        Domba::query()->whereKey($r->dam_id)->update(['status' => 'non_aktif']);

        $this->postJson($this->url($r), $this->payload())->assertCreated();
    }

    public function test_peternak_boleh_melaporkan_riwayat_yang_dideklarasikan_orang_lain(): void
    {
        // Sesuai kontrak (semua role, tidak dibatasi kandang). Dicatat sebagai keterbatasan di serah terima.
        $this->masuk(admin: false);
        $r = $this->riwayat();

        $this->postJson($this->url($r), $this->payload())->assertCreated();
    }

    public function test_laporan_tidak_memicu_recompute_modul_7(): void
    {
        $this->masuk();
        $r = $this->riwayat();
        Queue::fake();

        $this->postJson($this->url($r), $this->payload())->assertCreated();

        Queue::assertNothingPushed(); // anak pending/mati bukan kandidat; skor induk diperbarui jadwal harian
    }

    // ------------------------------------------------------------ ROLLBACK

    /**
     * Bukti ROLLBACK lewat HTTP biasa: tidak ada rule unique di request, jadi bentrok tag_id baru ketahuan oleh
     * constraint DB saat insert anak ke-3 — dua anak pertama sudah ter-insert lalu HARUS ikut batal.
     */
    public function test_rollback_total_bila_tag_id_anak_ketiga_bentrok(): void
    {
        $pelapor = $this->masuk();
        $r = $this->riwayat();
        Domba::factory()->create(['tag_id' => 'TAG-ADA']);
        $domba = Domba::query()->count();
        $performa = PerformaDomba::query()->count();

        $res = $this->postJson($this->url($r), $this->payload(['anak' => [
            $this->anak('jantan', 'hidup', 3.2),
            $this->anak('betina', 'hidup', 2.9),
            $this->anak('jantan', 'hidup', 3.0, 'tag-ada'), // beda huruf: collation tak peka → tetap bentrok
        ]]))
            ->assertStatus(409)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'tag_id sudah digunakan');

        $this->assertArrayHasKey('anak.2.tag_id', $res->json('errors'));

        // tidak ada SATU PUN baris anak/performa yang tersimpan (bukan 2 dari 3)
        $this->assertSame($domba, Domba::query()->count());
        $this->assertSame($performa, PerformaDomba::query()->count());
        $this->assertSame(0, Domba::query()->where('riwayat_perkawinan_id', $r->id)->count());
        // perubahan pada riwayat ikut batal
        $this->assertDatabaseHas('riwayat_perkawinan', ['id' => $r->id, 'tanggal_kelahiran' => null, 'kondisi_induk' => null, 'dilaporkan_oleh' => null]);
        // audit: yang gagal tercatat (di luar transaksi), yang sukses tidak ada
        $this->assertDatabaseHas('audit_log', ['action' => 'laporkan_kelahiran', 'object_id' => $r->id, 'result' => 'failed', 'actor_user_id' => $pelapor->id]);
        $this->assertDatabaseMissing('audit_log', ['action' => 'laporkan_kelahiran', 'object_id' => $r->id, 'result' => 'success']);

        // setelah tag diperbaiki, laporan yang sama sekarang berhasil (riwayat tidak terkunci status setengah jadi)
        $this->postJson($this->url($r), $this->payload(['anak' => [$this->anak('jantan', 'hidup', 3.0, 'TAG-BARU')]]))->assertCreated();
    }

    public function test_tag_id_duplikat_di_dalam_satu_payload_ditolak_422_sebelum_transaksi(): void
    {
        $this->masuk();
        $r = $this->riwayat();

        $this->postJson($this->url($r), $this->payload(['anak' => [
            $this->anak('jantan', 'hidup', 3.0, 'A-1'),
            $this->anak('betina', 'hidup', 3.0, 'a-1'),
        ]]))->assertStatus(422)->assertJsonValidationErrors(['anak.0.tag_id', 'anak.1.tag_id']);

        $this->assertSame(0, Domba::query()->where('riwayat_perkawinan_id', $r->id)->count());
    }

    public function test_tag_id_pada_anak_mati_ditolak(): void
    {
        $this->masuk();
        $r = $this->riwayat();

        $this->postJson($this->url($r), $this->payload(['anak' => [$this->anak('jantan', 'mati', null, 'X-1')]]))
            ->assertStatus(422)->assertJsonValidationErrors('anak.0.tag_id');
    }

    // ------------------------------------------------------------ laporan ganda / locking

    public function test_laporan_kedua_pada_riwayat_yang_sama_409_dan_tidak_menambah_baris(): void
    {
        $this->masuk();
        $r = $this->riwayat();
        $this->postJson($this->url($r), $this->payload())->assertCreated();
        $jumlah = Domba::query()->count();

        $this->postJson($this->url($r), $this->payload(['tanggal_kelahiran' => now()->subDay()->format('Y-m-d')]))
            ->assertStatus(409)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Kelahiran sudah dilaporkan');

        $this->assertSame($jumlah, Domba::query()->count());
        $this->assertDatabaseHas('riwayat_perkawinan', ['id' => $r->id, 'tanggal_kelahiran' => now()->subDays(2)->format('Y-m-d')]);
    }

    /**
     * Pembuktian pengecekan ulang DI DALAM kunci: instance yang dipegang pemanggil basi (tanggal_kelahiran NULL di memori,
     * sudah terisi di DB oleh "request lain"). Race sungguhan butuh dua proses; ini menguji bahwa service tidak
     * memercayai instance dari route binding.
     */
    public function test_instance_basi_dari_route_binding_tidak_dipercaya_cek_ulang_di_bawah_kunci(): void
    {
        $pelapor = User::factory()->peternak()->create();
        $basi = $this->riwayat();
        DB::table('riwayat_perkawinan')->where('id', $basi->id)->update([
            'tanggal_kelahiran' => now()->subDays(3)->format('Y-m-d'), 'kondisi_induk' => 'baik',
        ]);
        $this->assertNull($basi->tanggal_kelahiran);
        $jumlah = Domba::query()->count();

        try {
            app(PerkawinanService::class)->laporkanKelahiran($basi, [
                'tanggal_kelahiran' => now()->subDays(2)->format('Y-m-d'),
                'kondisi_induk' => 'cukup',
                'anak' => [['jenis_kelamin' => 'jantan', 'kondisi' => 'hidup', 'bobot_lahir' => 3.0]],
            ], $pelapor);
            $this->fail('KelahiranSudahDilaporkanException seharusnya dilempar');
        } catch (KelahiranSudahDilaporkanException) {
            $this->addToAssertionCount(1);
        }

        $this->assertSame($jumlah, Domba::query()->count());
        $this->assertDatabaseHas('riwayat_perkawinan', ['id' => $basi->id, 'kondisi_induk' => 'baik']); // data laporan pertama utuh
    }

    // ------------------------------------------------------------ validasi

    public static function payloadTidakValid(): array
    {
        $ok = ['jenis_kelamin' => 'jantan', 'kondisi' => 'hidup', 'bobot_lahir' => 3.0];

        return [
            'kondisi_induk contoh lama kontrak' => [['kondisi_induk' => 'sehat'], 'kondisi_induk'],
            'kondisi_induk kosong' => [['kondisi_induk' => null], 'kondisi_induk'],
            'anak kosong' => [['anak' => []], 'anak'],
            'anak terlalu banyak' => [['anak' => array_fill(0, 9, $ok)], 'anak'],
            'jenis kelamin salah' => [['anak' => [['jenis_kelamin' => 'x'] + $ok]], 'anak.0.jenis_kelamin'],
            'kondisi anak salah' => [['anak' => [['kondisi' => 'koma'] + $ok]], 'anak.0.kondisi'],
            'bobot di bawah batas' => [['anak' => [['bobot_lahir' => 0.1] + $ok]], 'anak.0.bobot_lahir'],
            'bobot di atas batas' => [['anak' => [['bobot_lahir' => 11] + $ok]], 'anak.0.bobot_lahir'],
            'bobot 3 desimal' => [['anak' => [['bobot_lahir' => 3.123] + $ok]], 'anak.0.bobot_lahir'],
            'tag_id terlalu panjang' => [['anak' => [['tag_id' => str_repeat('x', 51)] + $ok]], 'anak.0.tag_id'],
            'tanggal format salah' => [['tanggal_kelahiran' => '5 Nov 2026'], 'tanggal_kelahiran'],
            'tanggal jauh di depan' => [['tanggal_kelahiran' => date('Y-m-d', strtotime('+3 days'))], 'tanggal_kelahiran'], // now() belum tersedia di data provider
        ];
    }

    #[DataProvider('payloadTidakValid')]
    public function test_validasi_menolak_422_dan_tidak_membuat_baris(array $override, string $kolom): void
    {
        $this->masuk();
        $r = $this->riwayat();
        $jumlah = Domba::query()->count();

        $this->postJson($this->url($r), $this->payload($override))->assertStatus(422)->assertJsonValidationErrors($kolom);

        $this->assertSame($jumlah, Domba::query()->count());
        $this->assertDatabaseHas('riwayat_perkawinan', ['id' => $r->id, 'tanggal_kelahiran' => null]);
    }

    public function test_tanggal_kelahiran_sebelum_tanggal_kawin_ditolak_tetapi_tanpa_jendela_bunting(): void
    {
        $this->masuk();
        $r = $this->riwayat(['tanggal_kawin' => now()->subDays(10)->format('Y-m-d')]);

        $this->postJson($this->url($r), $this->payload(['tanggal_kelahiran' => now()->subDays(11)->format('Y-m-d')]))
            ->assertStatus(422)->assertJsonValidationErrors('tanggal_kelahiran');
        $this->assertSame(0, Domba::query()->where('riwayat_perkawinan_id', $r->id)->count());

        // hanya 10 hari setelah kawin (jauh di bawah ±150 hari) tetap DITERIMA: jendela bunting belum disetujui sebagai penolakan keras
        $this->postJson($this->url($r), $this->payload(['tanggal_kelahiran' => now()->subDay()->format('Y-m-d')]))->assertCreated();
    }

    public function test_riwayat_tidak_ada_atau_id_bukan_angka_murni_404(): void
    {
        $this->masuk();
        $r = $this->riwayat();

        $this->postJson($this->url(999999), $this->payload())->assertNotFound()->assertJsonPath('success', false);
        $this->postJson($this->url($r->id.'abc'), $this->payload())->assertNotFound()->assertJsonPath('success', false);
        $this->assertDatabaseHas('riwayat_perkawinan', ['id' => $r->id, 'tanggal_kelahiran' => null]);
    }
}
