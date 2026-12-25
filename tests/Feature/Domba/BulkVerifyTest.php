<?php

namespace Tests\Feature\Domba;

use App\Enums\StatusVerifikasi;
use App\Models\Domba;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Exceptions;
use RuntimeException;
use Tests\TestCase;

class BulkVerifyTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_dapat_bulk_verify_domba(): void
    {
        // Arrange
        $admin = User::factory()->admin()->create();
        $domba1 = Domba::factory()->pending()->create();
        $domba2 = Domba::factory()->pending()->create();
        $domba3 = Domba::factory()->pending()->create();

        // Act
        $response = $this->actingAs($admin)->postJson('/api/v1/domba/bulk-verify', [
            'ids' => [$domba1->id, $domba2->id, $domba3->id],
        ]);

        // Assert
        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'data' => [
                    'berhasil' => [$domba1->id, $domba2->id, $domba3->id],
                    'gagal' => [],
                ],
            ]);

        $this->assertDatabaseHas('domba', [
            'id' => $domba1->id,
            'status_verifikasi' => StatusVerifikasi::Terverifikasi->value,
        ]);
        $this->assertDatabaseHas('domba', [
            'id' => $domba2->id,
            'status_verifikasi' => StatusVerifikasi::Terverifikasi->value,
        ]);
        $this->assertDatabaseHas('domba', [
            'id' => $domba3->id,
            'status_verifikasi' => StatusVerifikasi::Terverifikasi->value,
        ]);
    }

    public function test_bulk_verify_tidak_mengeset_is_foundation_stock_dan_mempertahankan_induk_null_jika_tanpa_induk(): void
    {
        // Arrange
        $admin = User::factory()->admin()->create();
        $domba = Domba::factory()->pending()->create([
            'sire_id' => null,
            'dam_id' => null,
        ]);

        // Act
        $response = $this->actingAs($admin)->postJson('/api/v1/domba/bulk-verify', [
            'ids' => [$domba->id],
        ]);

        // Assert
        $response->assertStatus(200)
            ->assertJsonPath('data.berhasil.0', $domba->id);

        $this->assertDatabaseHas('domba', [
            'id' => $domba->id,
            'is_foundation_stock' => false,
            'sire_id' => null,
            'dam_id' => null,
        ]);
    }

    public function test_bulk_verify_tidak_mengeset_is_foundation_stock_jika_ada_induk(): void
    {
        // Arrange
        $admin = User::factory()->admin()->create();
        $sire = Domba::factory()->jantan()->create();
        $domba = Domba::factory()->pending()->create([
            'sire_id' => $sire->id,
            'dam_id' => null,
        ]);

        // Act
        $response = $this->actingAs($admin)->postJson('/api/v1/domba/bulk-verify', [
            'ids' => [$domba->id],
        ]);

        // Assert
        $response->assertStatus(200);

        $this->assertDatabaseHas('domba', [
            'id' => $domba->id,
            'is_foundation_stock' => false,
        ]);
    }

    public function test_bulk_verify_gagal_mencatat_id_dan_alasan(): void
    {
        // Arrange
        $admin = User::factory()->admin()->create();
        $domba1 = Domba::factory()->pending()->create();
        $domba2 = Domba::factory()->pending()->create();
        $invalidId = 999999;

        // Act
        $response = $this->actingAs($admin)->postJson('/api/v1/domba/bulk-verify', [
            'ids' => [$domba1->id, $invalidId, $domba2->id],
        ]);

        // Assert
        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'data' => [
                    'berhasil' => [$domba1->id, $domba2->id],
                ],
            ]);

        $gagal = $response->json('data.gagal');
        $this->assertCount(1, $gagal);
        $this->assertEquals($invalidId, $gagal[0]['id']);
        $this->assertSame('Gagal memverifikasi domba. Hubungi admin sistem.', $gagal[0]['alasan']);
    }

    public function test_bulk_verify_melaporkan_exception_dan_menyembunyikan_pesan_internal(): void
    {
        // Arrange
        Exceptions::fake([RuntimeException::class]);
        $admin = User::factory()->admin()->create();
        $domba = Domba::factory()->pending()->create();
        $this->mock(AuditLogger::class, function ($mock): void {
            $mock->shouldReceive('logModelChange')
                ->once()
                ->andThrow(new RuntimeException('detail database rahasia'));
        });

        // Act
        $response = $this->actingAs($admin)->postJson('/api/v1/domba/bulk-verify', [
            'ids' => [$domba->id],
        ]);

        // Assert
        $response->assertOk()
            ->assertJsonPath('data.gagal.0.alasan', 'Gagal memverifikasi domba. Hubungi admin sistem.');
        Exceptions::assertReported(RuntimeException::class);
    }

    public function test_bulk_verify_dicatat_di_audit_log(): void
    {
        // Arrange
        $admin = User::factory()->admin()->create();
        $domba1 = Domba::factory()->pending()->create();
        $domba2 = Domba::factory()->pending()->create();

        // Act
        $this->actingAs($admin)->postJson('/api/v1/domba/bulk-verify', [
            'ids' => [$domba1->id, $domba2->id],
        ]);

        // Assert
        $this->assertDatabaseHas('audit_log', [
            'action' => 'verify',
            'object_table' => 'domba',
            'object_id' => $domba1->id,
            'actor_user_id' => $admin->id,
        ]);
        $this->assertDatabaseHas('audit_log', [
            'action' => 'verify',
            'object_table' => 'domba',
            'object_id' => $domba2->id,
            'actor_user_id' => $admin->id,
        ]);
    }

    public function test_peternak_tidak_dapat_bulk_verify_domba(): void
    {
        // Arrange
        $peternak = User::factory()->peternak()->create();
        $domba = Domba::factory()->pending()->create();

        // Act
        $response = $this->actingAs($peternak)->postJson('/api/v1/domba/bulk-verify', [
            'ids' => [$domba->id],
        ]);

        // Assert
        $response->assertStatus(403);
    }

    public function test_bulk_verify_memerlukan_array_ids(): void
    {
        // Arrange
        $admin = User::factory()->admin()->create();

        // Act
        $response = $this->actingAs($admin)->postJson('/api/v1/domba/bulk-verify', [
            'ids' => 'not-an-array',
        ]);

        // Assert
        $response->assertStatus(422)
            ->assertJsonValidationErrors(['ids']);
    }

    public function test_bulk_verify_memerlukan_minimal_satu_id(): void
    {
        // Arrange
        $admin = User::factory()->admin()->create();

        // Act
        $response = $this->actingAs($admin)->postJson('/api/v1/domba/bulk-verify', [
            'ids' => [],
        ]);

        // Assert
        $response->assertStatus(422)
            ->assertJsonValidationErrors(['ids']);
    }

    public function test_bulk_verify_menggunakan_transaksi_per_item(): void
    {
        // Arrange
        $admin = User::factory()->admin()->create();
        $domba1 = Domba::factory()->pending()->create();
        $domba2 = Domba::factory()->pending()->create();
        $invalidId = 999999;

        // Act
        $response = $this->actingAs($admin)->postJson('/api/v1/domba/bulk-verify', [
            'ids' => [$domba1->id, $invalidId, $domba2->id],
        ]);

        // Assert - Domba1 dan Domba2 tetap terverifikasi meskipun invalidId gagal
        $this->assertDatabaseHas('domba', [
            'id' => $domba1->id,
            'status_verifikasi' => StatusVerifikasi::Terverifikasi->value,
        ]);
        $this->assertDatabaseHas('domba', [
            'id' => $domba2->id,
            'status_verifikasi' => StatusVerifikasi::Terverifikasi->value,
        ]);

        $response->assertJsonPath('data.berhasil', [$domba1->id, $domba2->id]);
        $this->assertCount(1, $response->json('data.gagal'));
    }

    public function test_unauthenticated_user_tidak_dapat_bulk_verify(): void
    {
        // Arrange
        $domba = Domba::factory()->pending()->create();

        // Act
        $response = $this->postJson('/api/v1/domba/bulk-verify', [
            'ids' => [$domba->id],
        ]);

        // Assert
        $response->assertStatus(401);
    }
}
