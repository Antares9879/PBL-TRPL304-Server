<?php

namespace Tests\Feature\Domba;

use App\Enums\StatusVerifikasi;
use App\Jobs\RecomputeKekerabatanJob;
use App\Models\Domba;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class VerifyDombaTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_dapat_memverifikasi_domba_pending(): void
    {
        // Arrange
        $admin = User::factory()->admin()->create();
        $sire = Domba::factory()->jantan()->create();
        $dam = Domba::factory()->betina()->create();
        $domba = Domba::factory()->pending()->create();

        // Act
        $response = $this->actingAs($admin)->postJson("/api/v1/domba/{$domba->id}/verify", [
            'tag_id' => 'DMB-VERIFIED',
            'sire_id' => $sire->id,
            'dam_id' => $dam->id,
            'is_foundation_stock' => false,
        ]);

        // Assert
        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'data' => [
                    'tag_id' => 'DMB-VERIFIED',
                    'status_verifikasi' => 'terverifikasi',
                    'sire_id' => $sire->id,
                    'dam_id' => $dam->id,
                    'is_foundation_stock' => false,
                ],
            ]);

        $this->assertDatabaseHas('domba', [
            'id' => $domba->id,
            'status_verifikasi' => StatusVerifikasi::Terverifikasi->value,
            'tag_id' => 'DMB-VERIFIED',
        ]);
    }

    public function test_verifikasi_dengan_induk_null_tetap_mempertahankan_tetua_yang_sudah_tersimpan(): void
    {
        // Arrange
        $admin = User::factory()->admin()->create();
        $sire = Domba::factory()->jantan()->create();
        $dam = Domba::factory()->betina()->create();
        $domba = Domba::factory()->pending()->create([
            'sire_id' => $sire->id,
            'dam_id' => $dam->id,
        ]);

        // Act
        $response = $this->actingAs($admin)->postJson("/api/v1/domba/{$domba->id}/verify", [
            'tag_id' => 'DMB-PRESERVE-PARENTS',
            'sire_id' => null,
            'dam_id' => null,
            'is_foundation_stock' => false,
        ]);

        // Assert
        $response->assertOk()
            ->assertJsonPath('data.sire_id', $sire->id)
            ->assertJsonPath('data.dam_id', $dam->id)
            ->assertJsonPath('data.is_foundation_stock', false);

        $this->assertDatabaseHas('domba', [
            'id' => $domba->id,
            'status_verifikasi' => StatusVerifikasi::Terverifikasi->value,
            'sire_id' => $sire->id,
            'dam_id' => $dam->id,
        ]);
    }

    public function test_admin_dapat_memverifikasi_domba_sebagai_foundation_stock(): void
    {
        // Arrange
        Queue::fake();
        $admin = User::factory()->admin()->create();
        $domba = Domba::factory()->pending()->create();

        // Act
        $response = $this->actingAs($admin)->postJson("/api/v1/domba/{$domba->id}/verify", [
            'tag_id' => 'DMB-FOUNDATION',
            'is_foundation_stock' => true,
        ]);

        // Assert
        $response->assertStatus(200)
            ->assertJsonPath('data.is_foundation_stock', true)
            ->assertJsonPath('data.sire_id', null)
            ->assertJsonPath('data.dam_id', null);

        Queue::assertPushed(
            RecomputeKekerabatanJob::class,
            fn (RecomputeKekerabatanJob $job): bool => $job->dombaId === null,
        );
    }

    public function test_verifikasi_menolak_foundation_stock_yang_memiliki_induk(): void
    {
        // Arrange
        $admin = User::factory()->admin()->create();
        $sire = Domba::factory()->jantan()->create();
        $dam = Domba::factory()->betina()->create();
        $domba = Domba::factory()->pending()->create();

        // Act
        $response = $this->actingAs($admin)->postJson("/api/v1/domba/{$domba->id}/verify", [
            'tag_id' => 'DMB-CONFLICT',
            'sire_id' => $sire->id,
            'dam_id' => $dam->id,
            'is_foundation_stock' => true,
        ]);

        // Assert
        $response->assertUnprocessable()
            ->assertJsonValidationErrors('is_foundation_stock')
            ->assertJsonPath('errors.is_foundation_stock.0', 'Foundation stock tidak boleh memiliki induk.');

        $this->assertDatabaseHas('domba', [
            'id' => $domba->id,
            'status_verifikasi' => StatusVerifikasi::Pending->value,
            'is_foundation_stock' => false,
            'sire_id' => null,
            'dam_id' => null,
        ]);
    }

    public function test_verifikasi_domba_dicatat_di_audit_log(): void
    {
        // Arrange
        $admin = User::factory()->admin()->create();
        $domba = Domba::factory()->pending()->create();

        // Act
        $this->actingAs($admin)->postJson("/api/v1/domba/{$domba->id}/verify", [
            'tag_id' => 'DMB-AUDIT',
        ]);

        // Assert
        $this->assertDatabaseHas('audit_log', [
            'action' => 'verify',
            'object_table' => 'domba',
            'object_id' => $domba->id,
            'actor_user_id' => $admin->id,
        ]);
    }

    public function test_tag_id_tidak_boleh_duplikat_saat_verifikasi(): void
    {
        // Arrange
        $admin = User::factory()->admin()->create();
        Domba::factory()->create(['tag_id' => 'DMB-EXISTING']);
        $domba = Domba::factory()->pending()->create();

        // Act
        $response = $this->actingAs($admin)->postJson("/api/v1/domba/{$domba->id}/verify", [
            'tag_id' => 'DMB-EXISTING',
        ]);

        // Assert
        $response->assertStatus(409)
            ->assertJson([
                'success' => false,
                'message' => 'tag_id sudah digunakan',
            ]);
    }

    public function test_verifikasi_dapat_mengubah_tag_id_jika_berbeda(): void
    {
        // Arrange
        $admin = User::factory()->admin()->create();
        $domba = Domba::factory()->pending()->create(['tag_id' => 'OLD-TAG']);

        // Act
        $response = $this->actingAs($admin)->postJson("/api/v1/domba/{$domba->id}/verify", [
            'tag_id' => 'NEW-TAG',
        ]);

        // Assert
        $response->assertStatus(200)
            ->assertJsonPath('data.tag_id', 'NEW-TAG');

        $this->assertDatabaseHas('domba', [
            'id' => $domba->id,
            'tag_id' => 'NEW-TAG',
        ]);
    }

    public function test_verifikasi_tidak_mengubah_tag_id_jika_sama(): void
    {
        // Arrange
        $admin = User::factory()->admin()->create();
        $domba = Domba::factory()->pending()->create(['tag_id' => 'SAME-TAG']);

        // Act
        $response = $this->actingAs($admin)->postJson("/api/v1/domba/{$domba->id}/verify", [
            'tag_id' => 'SAME-TAG',
        ]);

        // Assert
        $response->assertStatus(200)
            ->assertJsonPath('data.tag_id', 'SAME-TAG');
    }

    public function test_peternak_tidak_dapat_memverifikasi_domba(): void
    {
        // Arrange
        $peternak = User::factory()->peternak()->create();
        $domba = Domba::factory()->pending()->create();

        // Act
        $response = $this->actingAs($peternak)->postJson("/api/v1/domba/{$domba->id}/verify", [
            'tag_id' => 'DMB-FORBIDDEN',
        ]);

        // Assert
        $response->assertStatus(403);
    }

    public function test_verifikasi_domba_tidak_ditemukan_mengembalikan_404(): void
    {
        // Arrange
        $admin = User::factory()->admin()->create();

        // Act
        $response = $this->actingAs($admin)->postJson('/api/v1/domba/999999/verify', [
            'tag_id' => 'DMB-NOTFOUND',
        ]);

        // Assert
        $response->assertStatus(404)
            ->assertJson([
                'success' => false,
                'message' => 'Resource tidak ditemukan',
            ]);
    }

    public function test_verifikasi_mengembalikan_409_jika_domba_sudah_terverifikasi(): void
    {
        // Arrange
        $admin = User::factory()->admin()->create();
        $domba = Domba::factory()->pending()->create();

        // Simulasikan request pertama yang lebih dulu menyelesaikan verifikasi.
        DB::beginTransaction();
        $dombaLocked = Domba::where('id', $domba->id)->lockForUpdate()->first();
        $dombaLocked->status_verifikasi = StatusVerifikasi::Terverifikasi;
        $dombaLocked->save();
        DB::commit();

        // Act
        $response = $this->actingAs($admin)->postJson("/api/v1/domba/{$domba->id}/verify", [
            'tag_id' => 'DMB-CONCURRENT',
        ]);

        // Assert
        $response->assertStatus(409)
            ->assertJson([
                'success' => false,
                'message' => 'Domba sudah diverifikasi',
            ]);

        $this->assertDatabaseHas('domba', [
            'id' => $domba->id,
            'status_verifikasi' => StatusVerifikasi::Terverifikasi->value,
            'tag_id' => $domba->tag_id,
        ]);
        $this->assertDatabaseMissing('audit_log', [
            'action' => 'verify',
            'object_table' => 'domba',
            'object_id' => $domba->id,
        ]);
    }

    public function test_verifikasi_menolak_tetua_dengan_jenis_kelamin_yang_salah(): void
    {
        // Arrange
        $admin = User::factory()->admin()->create();
        $sire = Domba::factory()->betina()->create();
        $dam = Domba::factory()->jantan()->create();
        $domba = Domba::factory()->pending()->create();

        // Act
        $response = $this->actingAs($admin)->postJson("/api/v1/domba/{$domba->id}/verify", [
            'sire_id' => $sire->id,
            'dam_id' => $dam->id,
        ]);

        // Assert
        $response->assertStatus(422)
            ->assertJsonValidationErrors(['sire_id', 'dam_id'])
            ->assertJsonPath('errors.sire_id.0', 'sire_id harus individu berjenis kelamin jantan yang terdaftar.')
            ->assertJsonPath('errors.dam_id.0', 'dam_id harus individu berjenis kelamin betina yang terdaftar.');
        $this->assertDatabaseHas('domba', [
            'id' => $domba->id,
            'status_verifikasi' => StatusVerifikasi::Pending->value,
        ]);
    }

    public function test_verifikasi_menolak_domba_sebagai_sire_dirinya_sendiri(): void
    {
        // Arrange
        $admin = User::factory()->admin()->create();
        $domba = Domba::factory()->jantan()->pending()->create();

        // Act
        $response = $this->actingAs($admin)->postJson("/api/v1/domba/{$domba->id}/verify", [
            'sire_id' => $domba->id,
        ]);

        // Assert
        $response->assertStatus(422)
            ->assertJsonValidationErrors('sire_id')
            ->assertJsonPath('errors.sire_id.0', 'sire_id tidak boleh merujuk ke domba itu sendiri.');
        $this->assertDatabaseHas('domba', [
            'id' => $domba->id,
            'status_verifikasi' => StatusVerifikasi::Pending->value,
        ]);
    }

    public function test_verifikasi_menolak_domba_sebagai_dam_dirinya_sendiri(): void
    {
        // Arrange
        $admin = User::factory()->admin()->create();
        $domba = Domba::factory()->betina()->pending()->create();

        // Act
        $response = $this->actingAs($admin)->postJson("/api/v1/domba/{$domba->id}/verify", [
            'dam_id' => $domba->id,
        ]);

        // Assert
        $response->assertStatus(422)
            ->assertJsonValidationErrors('dam_id')
            ->assertJsonPath('errors.dam_id.0', 'dam_id tidak boleh merujuk ke domba itu sendiri.');
        $this->assertDatabaseHas('domba', [
            'id' => $domba->id,
            'status_verifikasi' => StatusVerifikasi::Pending->value,
        ]);
    }

    public function test_verifikasi_dapat_mengeset_sire_id_dan_dam_id_null(): void
    {
        // Arrange
        $admin = User::factory()->admin()->create();
        $sire = Domba::factory()->jantan()->create();
        $dam = Domba::factory()->betina()->create();
        $domba = Domba::factory()->pending()->create([
            'tag_id' => 'DMB-NULL-PARENTS',
            'sire_id' => $sire->id,
            'dam_id' => $dam->id,
        ]);

        // Act
        $response = $this->actingAs($admin)->postJson("/api/v1/domba/{$domba->id}/verify", [
            'tag_id' => $domba->tag_id,
            'sire_id' => null,
            'dam_id' => null,
            'is_foundation_stock' => true,
        ]);

        // Assert
        $response->assertStatus(200)
            ->assertJsonPath('data.sire_id', null)
            ->assertJsonPath('data.dam_id', null)
            ->assertJsonPath('data.is_foundation_stock', true);
    }

    public function test_unauthenticated_user_tidak_dapat_memverifikasi_domba(): void
    {
        // Arrange
        $domba = Domba::factory()->pending()->create();

        // Act
        $response = $this->postJson("/api/v1/domba/{$domba->id}/verify", [
            'tag_id' => 'DMB-UNAUTH',
        ]);

        // Assert
        $response->assertStatus(401);
    }
}
