<?php

namespace Tests\Feature\Domba;

use App\Enums\StatusDomba;
use App\Models\AuditLog;
use App\Models\Domba;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DeactivateDombaTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_dapat_menonaktifkan_domba(): void
    {
        // Arrange
        $admin = User::factory()->admin()->create();
        $domba = Domba::factory()->create(['status' => StatusDomba::Aktif]);

        // Act
        $response = $this->actingAs($admin)->postJson("/api/v1/domba/{$domba->id}/deactivate", [
            'alasan' => 'Domba mati',
        ]);

        // Assert
        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'data' => [
                    'status' => 'non_aktif',
                ],
            ]);

        $this->assertDatabaseHas('domba', [
            'id' => $domba->id,
            'status' => StatusDomba::NonAktif->value,
        ]);
    }

    public function test_penonaktifan_domba_dicatat_di_audit_log_dengan_alasan(): void
    {
        // Arrange
        $admin = User::factory()->admin()->create();
        $domba = Domba::factory()->create();

        // Act
        $this->actingAs($admin)->postJson("/api/v1/domba/{$domba->id}/deactivate", [
            'alasan' => 'Dijual ke peternak lain',
        ]);

        // Assert
        $this->assertDatabaseHas('audit_log', [
            'action' => 'deactivate',
            'object_table' => 'domba',
            'object_id' => $domba->id,
            'actor_user_id' => $admin->id,
        ]);

        $auditLog = AuditLog::where('object_id', $domba->id)
            ->where('action', 'deactivate')
            ->first();

        $this->assertNotNull($auditLog);
        $this->assertSame('Dijual ke peternak lain', $auditLog->detail['alasan']);
    }

    public function test_penonaktifan_tanpa_alasan_tetap_berhasil(): void
    {
        // Arrange
        $admin = User::factory()->admin()->create();
        $domba = Domba::factory()->create();

        // Act
        $response = $this->actingAs($admin)->postJson("/api/v1/domba/{$domba->id}/deactivate");

        // Assert
        $response->assertStatus(200);

        $this->assertDatabaseHas('domba', [
            'id' => $domba->id,
            'status' => StatusDomba::NonAktif->value,
        ]);
    }

    public function test_domba_tidak_dihapus_dari_database(): void
    {
        // Arrange
        $admin = User::factory()->admin()->create();
        $domba = Domba::factory()->create();
        $dombaId = $domba->id;

        // Act
        $this->actingAs($admin)->postJson("/api/v1/domba/{$domba->id}/deactivate", [
            'alasan' => 'Test soft delete',
        ]);

        // Assert - Data masih ada di database
        $this->assertDatabaseHas('domba', [
            'id' => $dombaId,
            'status' => StatusDomba::NonAktif->value,
        ]);

        // Pastikan record masih bisa diakses
        $dombaFromDb = Domba::find($dombaId);
        $this->assertNotNull($dombaFromDb);
        $this->assertEquals(StatusDomba::NonAktif, $dombaFromDb->status);
    }

    public function test_peternak_tidak_dapat_menonaktifkan_domba(): void
    {
        // Arrange
        $peternak = User::factory()->peternak()->create();
        $domba = Domba::factory()->create();

        // Act
        $response = $this->actingAs($peternak)->postJson("/api/v1/domba/{$domba->id}/deactivate", [
            'alasan' => 'Tidak berwenang',
        ]);

        // Assert
        $response->assertStatus(403);
    }

    public function test_penonaktifan_domba_tidak_ditemukan_mengembalikan_404(): void
    {
        // Arrange
        $admin = User::factory()->admin()->create();

        // Act
        $response = $this->actingAs($admin)->postJson('/api/v1/domba/999999/deactivate', [
            'alasan' => 'Domba tidak ada',
        ]);

        // Assert
        $response->assertStatus(404)
            ->assertJson([
                'success' => false,
                'message' => 'Resource tidak ditemukan',
            ]);
    }

    public function test_domba_yang_sudah_non_aktif_dapat_dinonaktifkan_lagi(): void
    {
        // Arrange
        $admin = User::factory()->admin()->create();
        $domba = Domba::factory()->nonAktif()->create();

        // Act
        $response = $this->actingAs($admin)->postJson("/api/v1/domba/{$domba->id}/deactivate", [
            'alasan' => 'Update alasan',
        ]);

        // Assert
        $response->assertStatus(200);

        $this->assertDatabaseHas('domba', [
            'id' => $domba->id,
            'status' => StatusDomba::NonAktif->value,
        ]);
    }

    public function test_unauthenticated_user_tidak_dapat_menonaktifkan_domba(): void
    {
        // Arrange
        $domba = Domba::factory()->create();

        // Act
        $response = $this->postJson("/api/v1/domba/{$domba->id}/deactivate", [
            'alasan' => 'Unauthorized',
        ]);

        // Assert
        $response->assertStatus(401);
    }
}
