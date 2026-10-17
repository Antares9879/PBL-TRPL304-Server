<?php

namespace Tests\Feature\Kekerabatan;

use App\Models\Domba;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * WAJIB dijalankan terhadap MySQL uji (mysql_test). BELUM PERNAH DIJALANKAN (ditulis tanpa Laravel/MySQL di sandbox).
 * Cache diisi langsung lewat DB agar pembacaan cache terbukti terpisah dari perhitungan.
 */
class KekerabatanEndpointTest extends TestCase
{
    use RefreshDatabase;

    private function masuk(): void
    {
        Sanctum::actingAs(User::factory()->peternak()->create());
    }

    private function cache(Domba $jantan, Domba $betina, float $f, string $label = 'aman', string $kep = 'tinggi'): void
    {
        DB::table('kekerabatan_cache')->insert([
            'pasangan_id_1' => $jantan->id, 'pasangan_id_2' => $betina->id,
            'nilai_f' => $f, 'label_risiko' => $label, 'tingkat_kepercayaan_data' => $kep,
            'terakhir_dihitung' => now(),
        ]);
    }

    private function skor(Domba $d, ?float $skor, string $status = 'cukup', ?string $catatan = 'langsung'): void
    {
        DB::table('skor_performa')->insert([
            'domba_id' => $d->id, 'skor_performa' => $skor, 'status_data' => $status,
            'catatan_agregasi' => $catatan, 'terakhir_dihitung' => now(),
        ]);
    }

    /** @return array{0:Domba,1:Domba} saudara kandung jantan & betina (F keturunan = 0,25) */
    private function saudaraKandung(): array
    {
        $s = Domba::factory()->jantan()->foundation()->create();
        $d = Domba::factory()->betina()->foundation()->create();

        return [
            Domba::factory()->jantan()->anakDari($s, $d)->breedingStock()->create(),
            Domba::factory()->betina()->anakDari($s, $d)->breedingStock()->create(),
        ];
    }

    // ------------------------------------------------------------ Mode 1

    public function test_tanpa_token_401(): void
    {
        $this->getJson('/api/v1/kekerabatan/check?domba_a=1&domba_b=2')->assertUnauthorized();
        $this->getJson('/api/v1/kekerabatan/recommend/1')->assertUnauthorized();
    }

    public function test_check_membaca_cache_bila_ada(): void
    {
        [$j, $b] = $this->saudaraKandung();
        $this->cache($j, $b, 0.12345, 'berisiko', 'sedang'); // nilai sengaja BUKAN hasil hitung (0,25)
        $this->masuk();

        $this->getJson("/api/v1/kekerabatan/check?domba_a={$j->id}&domba_b={$b->id}")
            ->assertOk()
            ->assertJsonPath('data.nilai_f', 0.12345)
            ->assertJsonPath('data.label_risiko', 'berisiko')
            ->assertJsonPath('data.tingkat_kepercayaan_data', 'sedang')
            ->assertJsonPath('meta.sumber', 'cache');
    }

    public function test_check_hitung_langsung_bila_tidak_ada_di_cache_dan_urutan_bebas(): void
    {
        [$j, $b] = $this->saudaraKandung();
        $this->masuk();

        foreach ([[$j, $b], [$b, $j]] as [$x, $y]) {
            $this->getJson("/api/v1/kekerabatan/check?domba_a={$x->id}&domba_b={$y->id}")
                ->assertOk()
                ->assertJsonPath('data.nilai_f', 0.25)
                ->assertJsonPath('data.label_risiko', 'berisiko')
                ->assertJsonPath('data.tingkat_kepercayaan_data', 'tinggi')
                ->assertJsonPath('meta.sumber', 'hitung_langsung');
        }
    }

    public function test_check_validasi(): void
    {
        $a = Domba::factory()->jantan()->create();
        $b = Domba::factory()->jantan()->create();
        $c = Domba::factory()->betina()->pending()->create();
        $this->masuk();

        $this->getJson("/api/v1/kekerabatan/check?domba_a={$a->id}&domba_b={$b->id}")
            ->assertStatus(422)->assertJsonValidationErrorFor('domba_b', 'errors');          // sama jenis kelamin
        $this->getJson("/api/v1/kekerabatan/check?domba_a={$a->id}&domba_b={$c->id}")
            ->assertStatus(422)->assertJsonValidationErrorFor('domba_b', 'errors');          // pending
        $this->getJson("/api/v1/kekerabatan/check?domba_a={$a->id}&domba_b={$a->id}")
            ->assertStatus(422)->assertJsonValidationErrorFor('domba_b', 'errors');          // individu sama
        $this->getJson("/api/v1/kekerabatan/check?domba_a={$a->id}&domba_b=999999")
            ->assertStatus(422)->assertJsonValidationErrorFor('domba_b', 'errors');          // tidak ada
        $this->getJson("/api/v1/kekerabatan/check?domba_a=1abc&domba_b={$a->id}")
            ->assertStatus(422)->assertJsonValidationErrorFor('domba_a', 'errors');          // bukan angka murni
        $this->getJson('/api/v1/kekerabatan/check')
            ->assertStatus(422)->assertJsonValidationErrors(['domba_a', 'domba_b']);
    }

    // ------------------------------------------------------------ Mode 2

    public function test_mode2_urut_f_naik_dengan_paginasi_tanpa_duplikat(): void
    {
        $basis = Domba::factory()->betina()->breedingStock()->create();
        $fList = [0.1, 0.0, 0.2, 0.05, 0.0];
        $jantan = [];
        foreach ($fList as $f) {
            $j = Domba::factory()->jantan()->breedingStock()->create();
            $this->cache($j, $basis, $f);
            $jantan[$j->id] = $f;
        }
        $this->masuk();

        $p1 = $this->getJson("/api/v1/kekerabatan/recommend/{$basis->id}?limit=2")
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.has_more', true)
            ->assertJsonPath('meta.mode', 'kekerabatan')
            ->assertJsonPath('meta.sumber', 'cache');
        $p2 = $this->getJson("/api/v1/kekerabatan/recommend/{$basis->id}?limit=2&cursor=".$p1->json('meta.next_cursor'))->assertOk();
        $p3 = $this->getJson("/api/v1/kekerabatan/recommend/{$basis->id}?limit=2&cursor=".$p2->json('meta.next_cursor'))->assertOk();

        $urut = array_merge(array_column($p1->json('data'), 'domba_id'), array_column($p2->json('data'), 'domba_id'), array_column($p3->json('data'), 'domba_id'));
        $f = array_map(fn ($id) => $jantan[$id], $urut);
        $terurut = $f;
        sort($terurut);

        $this->assertCount(5, array_unique($urut));
        $this->assertSame($terurut, $f);
        $this->assertFalse($p3->json('meta.has_more'));
        $this->assertNull($p3->json('meta.next_cursor'));
    }

    public function test_basis_bukan_breeding_stock_dihitung_langsung(): void
    {
        $s = Domba::factory()->jantan()->foundation()->create();
        $d = Domba::factory()->betina()->foundation()->create();
        $basis = Domba::factory()->jantan()->anakDari($s, $d)->create();          // status aktif, bukan breeding
        $saudari = Domba::factory()->betina()->anakDari($s, $d)->breedingStock()->create();
        $asing = Domba::factory()->betina()->foundation()->breedingStock()->create();
        $this->masuk();

        $this->getJson("/api/v1/kekerabatan/recommend/{$basis->id}")
            ->assertOk()
            ->assertJsonPath('meta.sumber', 'hitung_langsung')
            ->assertJsonPath('data.0.domba_id', $asing->id)
            ->assertJsonPath('data.0.nilai_f', 0)
            ->assertJsonPath('data.1.domba_id', $saudari->id)
            ->assertJsonPath('data.1.nilai_f', 0.25);
    }

    public function test_cache_tidak_lengkap_jatuh_ke_hitung_langsung(): void
    {
        $basis = Domba::factory()->betina()->breedingStock()->create();
        $j1 = Domba::factory()->jantan()->breedingStock()->create();
        Domba::factory()->jantan()->breedingStock()->create(); // tak ada baris cache
        $this->cache($j1, $basis, 0.1);
        $this->masuk();

        $this->getJson("/api/v1/kekerabatan/recommend/{$basis->id}")
            ->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('meta.sumber', 'hitung_langsung');
    }

    public function test_domba_id_bukan_angka_atau_tidak_ada_404_dan_pending_422(): void
    {
        $pending = Domba::factory()->pending()->create();
        $this->masuk();

        $this->getJson('/api/v1/kekerabatan/recommend/1abc')->assertNotFound();
        $this->getJson('/api/v1/kekerabatan/recommend/999999')->assertNotFound();
        $this->getJson("/api/v1/kekerabatan/recommend/{$pending->id}")->assertStatus(422);
    }

    public function test_parameter_dan_kursor_tidak_valid_422(): void
    {
        $basis = Domba::factory()->betina()->breedingStock()->create();
        $this->masuk();

        $this->getJson("/api/v1/kekerabatan/recommend/{$basis->id}?mode=ngawur")->assertStatus(422)->assertJsonValidationErrors('mode');
        $this->getJson("/api/v1/kekerabatan/recommend/{$basis->id}?mode=gabungan&profil=ngawur")->assertStatus(422)->assertJsonValidationErrors('profil');
        $this->getJson("/api/v1/kekerabatan/recommend/{$basis->id}?limit=101")->assertStatus(422)->assertJsonValidationErrors('limit');
        $this->getJson("/api/v1/kekerabatan/recommend/{$basis->id}?cursor=sampah")->assertStatus(422)->assertJsonValidationErrors('cursor');
    }

    // ------------------------------------------------------------ Mode 3

    public function test_mode3_indeks_seimbang_dan_tidak_cukup_di_belakang(): void
    {
        $basis = Domba::factory()->betina()->breedingStock()->create();
        $this->skor($basis, 0.6);

        $a = Domba::factory()->jantan()->breedingStock()->create();   // F 0,0625, skor 1,0 → 0,5·0,75 + 0,5·0,8 = 0,775
        $b = Domba::factory()->jantan()->breedingStock()->create();   // F 0, skor 0,2 → 0,5·1 + 0,5·0,4 = 0,7
        $c = Domba::factory()->jantan()->breedingStock()->create();   // skor tidak cukup → indeks null, paling belakang
        $this->cache($a, $basis, 0.0625, 'waspada');
        $this->cache($b, $basis, 0.0);
        $this->cache($c, $basis, 0.0);
        $this->skor($a, 1.0);
        $this->skor($b, 0.2);
        $this->skor($c, null, 'tidak_cukup', null);
        $this->masuk();

        $res = $this->getJson("/api/v1/kekerabatan/recommend/{$basis->id}?mode=gabungan&profil=seimbang")
            ->assertOk()
            ->assertJsonPath('meta.mode', 'gabungan')
            ->assertJsonPath('meta.profil', 'seimbang')
            ->assertJsonPath('data.0.domba_id', $a->id)
            ->assertJsonPath('data.0.indeks_gabungan', 0.775)
            ->assertJsonPath('data.0.skor_performa', 0.8)
            ->assertJsonPath('data.0.skor_basis', 0.6)
            ->assertJsonPath('data.0.skor_kandidat', 1)
            ->assertJsonPath('data.1.domba_id', $b->id)
            ->assertJsonPath('data.1.indeks_gabungan', 0.7)
            ->assertJsonPath('data.2.domba_id', $c->id)
            ->assertJsonPath('data.2.indeks_gabungan', null)
            ->assertJsonPath('data.2.status_data_performa', 'tidak_cukup');

        $this->assertNotNull($res->json('data.2.nilai_f'));
    }

    public function test_kursor_mode2_ditolak_di_mode3(): void
    {
        $basis = Domba::factory()->betina()->breedingStock()->create();
        foreach (range(1, 3) as $_) {
            $this->cache(Domba::factory()->jantan()->breedingStock()->create(), $basis, 0.0);
        }
        $this->masuk();

        $kursor = $this->getJson("/api/v1/kekerabatan/recommend/{$basis->id}?limit=1")->json('meta.next_cursor');

        $this->getJson("/api/v1/kekerabatan/recommend/{$basis->id}?mode=gabungan&limit=1&cursor={$kursor}")
            ->assertStatus(422)->assertJsonValidationErrors('cursor');
    }
}
