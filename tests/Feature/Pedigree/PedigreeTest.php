<?php

namespace Tests\Feature\Pedigree;

use App\Models\Domba;
use App\Models\User;
use App\Services\PedigreeService;
use Database\Seeders\DombaSimulasiSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/**
 * WAJIB dijalankan terhadap MySQL uji (mysql_test), bukan SQLite: konvensi 2.17.
 * Belum pernah dijalankan terhadap Laravel/MySQL asli (ditulis di sandbox tanpa Laravel).
 */
class PedigreeTest extends TestCase
{
    use RefreshDatabase;

    private function masuk(bool $admin = false): void
    {
        Sanctum::actingAs($admin ? User::factory()->admin()->create() : User::factory()->peternak()->create());
    }

    private function url(int|string $id, array $query = []): string
    {
        return "/api/v1/domba/{$id}/pedigree".($query === [] ? '' : '?'.http_build_query($query));
    }

    public function test_leluhur_tiga_generasi_membentuk_pohon_bersarang(): void
    {
        $kakek = Domba::factory()->jantan()->create();
        $nenek = Domba::factory()->betina()->create();
        $ayah = Domba::factory()->jantan()->anakDari($kakek, $nenek)->create();
        $ibu = Domba::factory()->betina()->foundation()->create();
        $anak = Domba::factory()->anakDari($ayah, $ibu)->create();
        $this->masuk();

        $this->getJson($this->url($anak->id, ['arah' => 'leluhur', 'kedalaman' => 3]))
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.id', $anak->id)
            ->assertJsonPath('data.kelengkapan_data', 'lengkap')
            ->assertJsonPath('data.sire.id', $ayah->id)
            ->assertJsonPath('data.sire.sire.id', $kakek->id)
            ->assertJsonPath('data.sire.dam.id', $nenek->id)
            ->assertJsonPath('data.dam.id', $ibu->id)
            ->assertJsonPath('data.dam.sire', null)
            ->assertJsonPath('meta.terpotong', false)
            ->assertJsonPath('meta.jumlah_simpul', 5);
    }

    public function test_default_arah_leluhur_dan_kedalaman_empat(): void
    {
        $d = Domba::factory()->create();
        $this->masuk();

        $this->getJson($this->url($d->id))
            ->assertOk()
            ->assertJsonPath('meta.arah', 'leluhur')
            ->assertJsonPath('meta.kedalaman', 4);
    }

    public function test_pedigree_collapse_kakek_sama_muncul_di_dua_cabang(): void
    {
        $x = Domba::factory()->jantan()->create();
        $a = Domba::factory()->betina()->create();
        $b = Domba::factory()->betina()->create();
        $ayah = Domba::factory()->jantan()->anakDari($x, $a)->create();
        $ibu = Domba::factory()->betina()->anakDari($x, $b)->create();
        $anak = Domba::factory()->anakDari($ayah, $ibu)->create();
        $this->masuk();

        $this->getJson($this->url($anak->id, ['kedalaman' => 2]))
            ->assertOk()
            ->assertJsonPath('data.sire.sire.id', $x->id)
            ->assertJsonPath('data.dam.sire.id', $x->id)
            ->assertJsonPath('meta.jumlah_simpul', 7);
    }

    public function test_foundation_stock_berbeda_dari_data_hilang_dan_dari_tetua_sebagian(): void
    {
        $foundation = Domba::factory()->jantan()->foundation()->create();
        $hilang = Domba::factory()->betina()->create();   // sire/dam NULL, tanpa flag
        $anak = Domba::factory()->anakDari($foundation, $hilang)->create();
        $setengah = Domba::factory()->anakDari($foundation, null)->create();
        $this->masuk();

        $this->getJson($this->url($anak->id, ['kedalaman' => 1]))
            ->assertOk()
            ->assertJsonPath('data.sire.kelengkapan_data', 'foundation')
            ->assertJsonPath('data.dam.kelengkapan_data', 'tidak_diketahui');

        $this->getJson($this->url($setengah->id, ['kedalaman' => 1]))
            ->assertJsonPath('data.kelengkapan_data', 'sebagian')
            ->assertJsonPath('data.dam', null);
    }

    public function test_domba_tanpa_tetua_mengembalikan_akar_saja(): void
    {
        $d = Domba::factory()->create();
        $this->masuk();

        $this->getJson($this->url($d->id))
            ->assertOk()
            ->assertJsonPath('data.sire', null)
            ->assertJsonPath('data.dam', null)
            ->assertJsonPath('data.terpotong', false)
            ->assertJsonPath('meta.jumlah_simpul', 1);
    }

    public function test_leluhur_terpotong_di_batas_kedalaman(): void
    {
        $kakek = Domba::factory()->jantan()->create();
        $ayah = Domba::factory()->jantan()->anakDari($kakek, null)->create();
        $anak = Domba::factory()->anakDari($ayah, null)->create();
        $this->masuk();

        $this->getJson($this->url($anak->id, ['kedalaman' => 1]))
            ->assertOk()
            ->assertJsonPath('data.terpotong', false)
            ->assertJsonPath('data.sire.id', $ayah->id)
            ->assertJsonPath('data.sire.terpotong', true)
            ->assertJsonPath('data.sire.sire', null)
            ->assertJsonPath('meta.terpotong', true);
    }

    public function test_keturunan_membentuk_anak_bersarang_dan_terpotong_di_batas_kedalaman(): void
    {
        $kakek = Domba::factory()->jantan()->create();
        $ayah = Domba::factory()->jantan()->anakDari($kakek, null)->create();
        $anak = Domba::factory()->anakDari($ayah, null)->create();
        $this->masuk();

        $this->getJson($this->url($kakek->id, ['arah' => 'keturunan', 'kedalaman' => 1]))
            ->assertOk()
            ->assertJsonPath('data.anak.0.id', $ayah->id)
            ->assertJsonPath('data.anak.0.terpotong', true)   // masih punya anak ($anak), tak diekspansi
            ->assertJsonPath('data.anak.0.anak', [])
            ->assertJsonPath('meta.terpotong', true);

        $this->getJson($this->url($kakek->id, ['arah' => 'keturunan', 'kedalaman' => 2]))
            ->assertJsonPath('data.anak.0.anak.0.id', $anak->id)
            ->assertJsonPath('data.anak.0.anak.0.terpotong', false)
            ->assertJsonPath('meta.terpotong', false);
    }

    public function test_keturunan_terkena_batas_simpul(): void
    {
        $this->app->when(PedigreeService::class)->needs('$batasSimpul')->give(4);
        $sire = Domba::factory()->jantan()->create();
        Domba::factory()->count(6)->anakDari($sire, null)->create();
        $this->masuk();

        $this->getJson($this->url($sire->id, ['arah' => 'keturunan', 'kedalaman' => 2]))
            ->assertOk()
            ->assertJsonPath('meta.jumlah_simpul', 4)
            ->assertJsonPath('meta.batas_simpul', 4)
            ->assertJsonPath('meta.terpotong', true)
            ->assertJsonPath('data.terpotong', true)
            ->assertJsonCount(3, 'data.anak');
    }

    public function test_jumlah_query_tidak_bergantung_ukuran_pohon(): void
    {
        $kecil = Domba::factory()->jantan()->create();
        Domba::factory()->anakDari($kecil, null)->create();
        $besar = Domba::factory()->jantan()->create();
        $tengah = Domba::factory()->count(5)->anakDari($besar, null)->create();
        foreach ($tengah as $t) {
            Domba::factory()->count(3)->anakDari($t, null)->create();
        }
        $this->masuk();
        $this->getJson($this->url($kecil->id, ['arah' => 'keturunan']))->assertOk(); // pemanasan

        DB::enableQueryLog();
        $this->getJson($this->url($kecil->id, ['arah' => 'keturunan', 'kedalaman' => 3]))->assertOk();
        $a = count(DB::getQueryLog());
        DB::flushQueryLog();
        $this->getJson($this->url($besar->id, ['arah' => 'keturunan', 'kedalaman' => 3]))->assertOk();
        $b = count(DB::getQueryLog());

        $this->assertSame($a, $b);
    }

    // ------------------------------------------------------------ validasi & keamanan

    public static function parameterTidakValid(): array
    {
        return [
            'kedalaman 0' => ['kedalaman', '0'],
            'kedalaman 7' => ['kedalaman', '7'],
            'kedalaman negatif' => ['kedalaman', '-1'],
            'kedalaman bukan angka' => ['kedalaman', 'abc'],
            'kedalaman desimal' => ['kedalaman', '3.5'],
            'arah di luar enum' => ['arah', 'samping'],
        ];
    }

    #[DataProvider('parameterTidakValid')]
    public function test_parameter_tidak_valid_ditolak_422(string $param, string $nilai): void
    {
        $d = Domba::factory()->create();
        $this->masuk();

        $this->getJson($this->url($d->id, [$param => $nilai]))
            ->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonValidationErrorFor($param, 'errors');
    }

    public function test_batas_kedalaman_1_dan_6_diterima(): void
    {
        $d = Domba::factory()->create();
        $this->masuk();

        $this->getJson($this->url($d->id, ['kedalaman' => 1]))->assertOk();
        $this->getJson($this->url($d->id, ['kedalaman' => 6]))->assertOk();
    }

    public static function payloadInjeksi(): array
    {
        return [
            'kedalaman OR' => ['kedalaman', "3 OR 1=1"],
            'kedalaman DROP' => ['kedalaman', "3; DROP TABLE domba; --"],
            'arah quote' => ['arah', "leluhur' OR '1'='1"],
            'arah DROP' => ['arah', "leluhur'; DROP TABLE domba; --"],
        ];
    }

    #[DataProvider('payloadInjeksi')]
    public function test_payload_injeksi_pada_query_string_ditolak_dan_tabel_utuh(string $param, string $payload): void
    {
        $d = Domba::factory()->create();
        $sebelum = Domba::count();
        $this->masuk();

        $this->getJson($this->url($d->id, [$param => $payload]))->assertStatus(422);

        $this->assertTrue(Schema::hasTable('domba'));
        $this->assertSame($sebelum, Domba::count());
    }

    public static function idBerbahaya(): array
    {
        return [
            'sufiks huruf (cast MySQL ke 1)' => ['1abc'],
            'OR 1=1' => ['1%20OR%201%3D1'],
            'DROP' => ['1%3BDROP%20TABLE%20domba'],
        ];
    }

    #[DataProvider('idBerbahaya')]
    public function test_id_di_path_yang_bukan_angka_murni_404_dan_tabel_utuh(string $id): void
    {
        Domba::factory()->create();
        $sebelum = Domba::count();
        $this->masuk();

        $this->getJson($this->url($id))->assertNotFound()->assertJsonPath('success', false);

        $this->assertTrue(Schema::hasTable('domba'));
        $this->assertSame($sebelum, Domba::count());
    }

    public function test_domba_tidak_ada_404(): void
    {
        $this->masuk();

        $this->getJson($this->url(999999))->assertNotFound()->assertJsonPath('success', false);
    }

    public function test_tanpa_token_401(): void
    {
        $d = Domba::factory()->create();

        $this->getJson($this->url($d->id))->assertUnauthorized();
    }

    public function test_admin_dan_peternak_sama_sama_boleh(): void
    {
        $d = Domba::factory()->create();

        $this->masuk(admin: true);
        $this->getJson($this->url($d->id))->assertOk();

        $this->masuk(admin: false);
        $this->getJson($this->url($d->id))->assertOk();
    }

    public function test_entri_pending_tampil_dengan_status_verifikasi_dan_tag_id_null(): void
    {
        $pending = Domba::factory()->pending()->create();
        $this->masuk();

        $this->getJson($this->url($pending->id, ['kedalaman' => 1]))
            ->assertOk()
            ->assertJsonPath('data.status_verifikasi', 'pending')
            ->assertJsonPath('data.tag_id', null);
    }

    // ------------------------------------------------------------ data simulasi

    #[Group('lambat')]
    public function test_pejantan_favorit_data_simulasi_terpotong_dan_respons_wajar(): void
    {
        $this->seed(UserSeeder::class);
        $this->seed(DombaSimulasiSeeder::class);
        $favorit = DB::table('domba')->whereNotNull('sire_id')
            ->select('sire_id', DB::raw('COUNT(*) AS jumlah'))
            ->groupBy('sire_id')->orderByDesc('jumlah')->first();
        $this->masuk();

        $mulai = microtime(true);
        $res = $this->getJson($this->url($favorit->sire_id, ['arah' => 'keturunan', 'kedalaman' => 6]));
        $detik = microtime(true) - $mulai;

        $res->assertOk()->assertJsonPath('meta.terpotong', true);
        $this->assertLessThanOrEqual(500, $res->json('meta.jumlah_simpul'));
        $this->assertLessThan(3.0, $detik);   // ambang kasar; sesuaikan dengan mesin tim
    }
}
