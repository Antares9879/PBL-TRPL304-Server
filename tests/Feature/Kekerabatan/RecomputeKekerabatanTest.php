<?php

namespace Tests\Feature\Kekerabatan;

use App\Jobs\RecomputeKekerabatanJob;
use App\Models\Domba;
use App\Services\KekerabatanService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/** MySQL uji wajib. BELUM PERNAH DIJALANKAN. */
class RecomputeKekerabatanTest extends TestCase
{
    use RefreshDatabase;

    public function test_penuh_mengisi_hasil_kali_dan_nilai_f_benar(): void
    {
        $s = Domba::factory()->jantan()->foundation()->create();
        $d = Domba::factory()->betina()->foundation()->create();
        $j1 = Domba::factory()->jantan()->anakDari($s, $d)->breedingStock()->create();
        $b1 = Domba::factory()->betina()->anakDari($s, $d)->breedingStock()->create(); // saudara kandung j1
        $b2 = Domba::factory()->betina()->foundation()->breedingStock()->create();
        Domba::factory()->betina()->breedingStock()->pending()->create();   // pending: bukan kandidat
        Domba::factory()->jantan()->create();                                  // aktif: bukan kandidat

        $r = app(KekerabatanService::class)->hitungPenuh();

        $this->assertSame(2, $r['baris']);
        $this->assertDatabaseCount('kekerabatan_cache', 2);
        $this->assertEquals(0.25, DB::table('kekerabatan_cache')->where(['pasangan_id_1' => $j1->id, 'pasangan_id_2' => $b1->id])->value('nilai_f'));
        $this->assertEquals(0, DB::table('kekerabatan_cache')->where(['pasangan_id_1' => $j1->id, 'pasangan_id_2' => $b2->id])->value('nilai_f'));
        $this->assertSame('berisiko', DB::table('kekerabatan_cache')->where(['pasangan_id_1' => $j1->id, 'pasangan_id_2' => $b1->id])->value('label_risiko'));
    }

    public function test_penuh_dijalankan_ulang_membuang_baris_basi(): void
    {
        $j = Domba::factory()->jantan()->breedingStock()->create();
        $b1 = Domba::factory()->betina()->breedingStock()->create();
        $b2 = Domba::factory()->betina()->breedingStock()->create();
        $service = app(KekerabatanService::class);
        $service->hitungPenuh();
        $this->assertDatabaseCount('kekerabatan_cache', 2);

        $b2->forceFill(['status' => 'non_aktif'])->save();
        $service->hitungPenuh();

        $this->assertDatabaseCount('kekerabatan_cache', 1);
        $this->assertDatabaseHas('kekerabatan_cache', ['pasangan_id_1' => $j->id, 'pasangan_id_2' => $b1->id]);
    }

    public function test_tanpa_breeding_stock_cache_dikosongkan(): void
    {
        $j = Domba::factory()->jantan()->breedingStock()->create();
        $b = Domba::factory()->betina()->breedingStock()->create();
        $service = app(KekerabatanService::class);
        $service->hitungPenuh();
        $j->forceFill(['status' => 'non_aktif'])->save();

        $service->hitungPenuh();

        $this->assertDatabaseCount('kekerabatan_cache', 0);
    }

    public function test_inkremental_menambah_dan_menghapus_pasangan_satu_individu(): void
    {
        $b = Domba::factory()->betina()->breedingStock()->count(3)->create();
        $service = app(KekerabatanService::class);
        $service->hitungPenuh();
        $this->assertDatabaseCount('kekerabatan_cache', 0); // belum ada jantan

        $j = Domba::factory()->jantan()->breedingStock()->create();
        $this->assertSame(3, $service->hitungInkremental($j->id)['baris']);
        $this->assertDatabaseCount('kekerabatan_cache', 3);

        $j->forceFill(['status' => 'non_aktif'])->save();
        $service->hitungInkremental($j->id);
        $this->assertDatabaseCount('kekerabatan_cache', 0);
    }

    public function test_inkremental_memperbarui_terakhir_dihitung_dan_nilai_saat_tetua_berubah(): void
    {
        $s = Domba::factory()->jantan()->foundation()->create();
        $d = Domba::factory()->betina()->foundation()->create();
        $j = Domba::factory()->jantan()->anakDari($s, $d)->breedingStock()->create();
        $b = Domba::factory()->betina()->foundation()->breedingStock()->create();
        $service = app(KekerabatanService::class);
        $service->hitungPenuh();
        $this->assertEquals(0, DB::table('kekerabatan_cache')->value('nilai_f'));

        $b->forceFill(['sire_id' => $s->id, 'dam_id' => $d->id, 'is_foundation_stock' => false])->save();
        $service->hitungInkremental($b->id);

        $this->assertEquals(0.25, DB::table('kekerabatan_cache')->value('nilai_f'));
    }

    public function test_command_penuh_dan_validasi_opsi(): void
    {
        Domba::factory()->jantan()->breedingStock()->create();
        Domba::factory()->betina()->breedingStock()->create();

        $this->artisan('kekerabatan:recompute', ['--full' => true])->assertExitCode(0);
        $this->assertDatabaseCount('kekerabatan_cache', 1);
        $this->artisan('kekerabatan:recompute')->assertExitCode(1);
        $this->artisan('kekerabatan:recompute', ['--full' => true, '--domba' => '1'])->assertExitCode(1);
        $this->artisan('kekerabatan:recompute', ['--domba' => '1abc'])->assertExitCode(1);
    }

    public function test_job_unik_per_target_dan_masuk_antrian_setelah_commit(): void
    {
        $this->assertSame('penuh', RecomputeKekerabatanJob::penuh()->uniqueId());
        $this->assertSame('domba-7', RecomputeKekerabatanJob::inkremental(7)->uniqueId());
        $this->assertTrue(RecomputeKekerabatanJob::penuh()->afterCommit);

        Queue::fake();
        dispatch(RecomputeKekerabatanJob::penuh());
        Queue::assertPushed(RecomputeKekerabatanJob::class);
    }
}
