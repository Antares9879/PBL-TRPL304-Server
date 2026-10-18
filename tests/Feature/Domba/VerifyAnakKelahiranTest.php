<?php

namespace Tests\Feature\Domba;

use App\Models\Domba;
use App\Models\RiwayatPerkawinan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Tes untuk patch DombaController::verify (anak kelahiran_tercatat tidak boleh kehilangan tetua).
 * BELUM PERNAH DIJALANKAN. Berlaku setelah patch di docs/serah-terima-modul4.md diterapkan.
 */
class VerifyAnakKelahiranTest extends TestCase
{
    use RefreshDatabase;

    private function anakPending(): Domba
    {
        $riwayat = RiwayatPerkawinan::factory()->sudahMelahirkan()->create();

        return Domba::factory()->dariKelahiran($riwayat)->create();
    }

    public function test_verifikasi_hanya_dengan_tag_id_mempertahankan_tetua_dan_flag(): void
    {
        $admin = User::factory()->admin()->create();
        $anak = $this->anakPending();

        $this->actingAs($admin)->postJson("/api/v1/domba/{$anak->id}/verify", ['tag_id' => 'LHR-100'])
            ->assertOk()
            ->assertJsonPath('data.status_verifikasi', 'terverifikasi')
            ->assertJsonPath('data.sire_id', $anak->sire_id)
            ->assertJsonPath('data.dam_id', $anak->dam_id)
            ->assertJsonPath('data.is_foundation_stock', false);

        $this->assertDatabaseHas('domba', ['id' => $anak->id, 'sire_id' => $anak->sire_id, 'dam_id' => $anak->dam_id, 'tag_id' => 'LHR-100']);
    }

    public function test_verifikasi_anak_kelahiran_tanpa_tag_id_ditolak(): void
    {
        $admin = User::factory()->admin()->create();
        $anak = $this->anakPending();

        $this->actingAs($admin)->postJson("/api/v1/domba/{$anak->id}/verify", [])
            ->assertStatus(422)->assertJsonValidationErrors('tag_id');
        $this->assertDatabaseHas('domba', ['id' => $anak->id, 'status_verifikasi' => 'pending']);
    }

    public function test_mengubah_tetua_anak_kelahiran_ditolak_dan_mengirim_tetua_yang_sama_diterima(): void
    {
        $admin = User::factory()->admin()->create();
        $anak = $this->anakPending();
        $lain = Domba::factory()->jantan()->create();

        $this->actingAs($admin)->postJson("/api/v1/domba/{$anak->id}/verify", ['tag_id' => 'LHR-101', 'sire_id' => $lain->id])
            ->assertStatus(422)->assertJsonValidationErrors('sire_id');
        $this->assertDatabaseHas('domba', ['id' => $anak->id, 'sire_id' => $anak->sire_id, 'status_verifikasi' => 'pending']);

        $this->actingAs($admin)->postJson("/api/v1/domba/{$anak->id}/verify", [
            'tag_id' => 'LHR-101', 'sire_id' => $anak->sire_id, 'dam_id' => $anak->dam_id,
        ])->assertOk();
    }

    public function test_anak_kelahiran_tidak_bisa_dijadikan_foundation(): void
    {
        $admin = User::factory()->admin()->create();
        $anak = $this->anakPending();

        $this->actingAs($admin)->postJson("/api/v1/domba/{$anak->id}/verify", ['tag_id' => 'LHR-102', 'is_foundation_stock' => true])
            ->assertStatus(422)->assertJsonValidationErrors('is_foundation_stock');
    }

    public function test_entri_non_kelahiran_tanpa_kunci_sire_dam_tidak_lagi_menghapus_tetua(): void
    {
        $admin = User::factory()->admin()->create();
        $sire = Domba::factory()->jantan()->create();
        $dam = Domba::factory()->betina()->create();
        $pending = Domba::factory()->pending()->state(['sire_id' => $sire->id, 'dam_id' => $dam->id])->create();

        $this->actingAs($admin)->postJson("/api/v1/domba/{$pending->id}/verify", ['tag_id' => 'MAN-001'])->assertOk();

        $this->assertDatabaseHas('domba', ['id' => $pending->id, 'sire_id' => $sire->id, 'dam_id' => $dam->id]);
    }
}
