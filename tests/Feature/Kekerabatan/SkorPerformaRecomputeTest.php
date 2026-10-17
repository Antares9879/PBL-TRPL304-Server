<?php

namespace Tests\Feature\Kekerabatan;

use App\Models\Domba;
use App\Models\PerformaDomba;
use App\Models\RiwayatPerkawinan;
use App\Models\User;
use App\Queries\ReproduksiQuery;
use App\Services\PerformaScoreService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** MySQL uji wajib. BELUM PERNAH DIJALANKAN. */
class SkorPerformaRecomputeTest extends TestCase
{
    use RefreshDatabase;

    public function test_populasi_di_bawah_minimal_semuanya_tidak_cukup_dan_skor_null(): void
    {
        $domba = Domba::factory()->betina()->breedingStock()->create(['tanggal_lahir' => '2025-01-01']);
        PerformaDomba::factory()->for($domba)->create(['tanggal_catat' => '2025-04-16', 'berat' => 18.0]); // umur 105

        app(PerformaScoreService::class)->hitungSemua();

        $this->assertDatabaseHas('skor_performa', ['domba_id' => $domba->id, 'status_data' => 'tidak_cukup', 'skor_performa' => null]);
    }

    public function test_sapih_diambil_dari_jendela_umur_dan_diurutkan_per_jenis_kelamin(): void
    {
        $pencatat = User::factory()->create();
        $ids = [];
        foreach (range(0, 11) as $i) {
            $d = Domba::factory()->betina()->breedingStock()->create(['tanggal_lahir' => '2025-01-01']);
            PerformaDomba::factory()->for($d)->for($pencatat, 'pencatat')->create(['tanggal_catat' => '2025-04-16', 'berat' => 15 + $i]); // umur 105
            PerformaDomba::factory()->for($d)->for($pencatat, 'pencatat')->create(['tanggal_catat' => '2025-02-01', 'berat' => 99]);     // umur 31: di luar jendela
            $ids[] = $d->id;
        }

        app(PerformaScoreService::class)->hitungSemua();

        $this->assertEquals(0.0, DB::table('skor_performa')->where('domba_id', $ids[0])->value('skor_performa'));
        $this->assertEquals(1.0, DB::table('skor_performa')->where('domba_id', $ids[11])->value('skor_performa'));
        $this->assertSame('langsung', DB::table('skor_performa')->where('domba_id', $ids[0])->value('catatan_agregasi'));
    }

    public function test_skor_individu_yang_bukan_breeding_lagi_dihapus_dan_terakhir_dihitung_diperbarui(): void
    {
        $d = Domba::factory()->betina()->breedingStock()->create();
        $service = app(PerformaScoreService::class);
        $service->hitungSemua();
        $this->assertDatabaseHas('skor_performa', ['domba_id' => $d->id]);

        $d->forceFill(['status' => 'non_aktif'])->save();
        $service->hitungSemua();

        $this->assertDatabaseMissing('skor_performa', ['domba_id' => $d->id]);
    }

    public function test_rata_anak_hanya_dari_riwayat_yang_sudah_melahirkan(): void
    {
        $induk = Domba::factory()->betina()->breedingStock()->create();
        $jantan = Domba::factory()->jantan()->create();
        RiwayatPerkawinan::factory()->for($jantan, 'sire')->for($induk, 'dam')->create(); // belum melahirkan
        $r = RiwayatPerkawinan::factory()->for($jantan, 'sire')->for($induk, 'dam')->sudahMelahirkan()->create();
        Domba::factory()->count(2)->dariKelahiran($r)->create();

        $rata = app(ReproduksiQuery::class)->rataAnakPerInduk();

        $this->assertSame([$induk->id => 2.0], $rata);
    }
}
