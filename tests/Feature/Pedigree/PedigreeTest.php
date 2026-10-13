<?php

namespace Tests\Feature\Pedigree;

use App\Models\Domba;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PedigreeTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_dapat_melihat_pedigree_leluhur(): void
    {
        // Arrange
        $admin = User::factory()->admin()->create();

        // Membuat struktur silsilah: kakek-nenek -> ayah-ibu -> anak
        $kakek = Domba::factory()->jantan()->create(['tag_id' => 'KAKEK', 'nama' => 'Kakek']);
        $nenek = Domba::factory()->betina()->create(['tag_id' => 'NENEK', 'nama' => 'Nenek']);
        $ayah = Domba::factory()->jantan()->anakDari($kakek, $nenek)->create(['tag_id' => 'AYAH', 'nama' => 'Ayah']);

        $kakek2 = Domba::factory()->jantan()->create(['tag_id' => 'KAKEK2', 'nama' => 'Kakek2']);
        $nenek2 = Domba::factory()->betina()->create(['tag_id' => 'NENEK2', 'nama' => 'Nenek2']);
        $ibu = Domba::factory()->betina()->anakDari($kakek2, $nenek2)->create(['tag_id' => 'IBU', 'nama' => 'Ibu']);

        $anak = Domba::factory()->anakDari($ayah, $ibu)->create(['tag_id' => 'ANAK', 'nama' => 'Anak']);

        // Act
        $response = $this->actingAs($admin)->getJson("/api/v1/domba/{$anak->id}/pedigree?arah=leluhur&kedalaman=3");

        // Assert
        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'data' => [
                    'id' => $anak->id,
                    'tag_id' => 'ANAK',
                    'nama' => 'Anak',
                    'sire' => [
                        'id' => $ayah->id,
                        'tag_id' => 'AYAH',
                        'nama' => 'Ayah',
                        'sire' => [
                            'id' => $kakek->id,
                            'tag_id' => 'KAKEK',
                        ],
                        'dam' => [
                            'id' => $nenek->id,
                            'tag_id' => 'NENEK',
                        ],
                    ],
                    'dam' => [
                        'id' => $ibu->id,
                        'tag_id' => 'IBU',
                        'nama' => 'Ibu',
                        'sire' => [
                            'id' => $kakek2->id,
                            'tag_id' => 'KAKEK2',
                        ],
                        'dam' => [
                            'id' => $nenek2->id,
                            'tag_id' => 'NENEK2',
                        ],
                    ],
                ],
            ]);
    }

    public function test_peternak_dapat_melihat_pedigree_leluhur(): void
    {
        // Arrange
        $peternak = User::factory()->peternak()->create();
        $ayah = Domba::factory()->jantan()->create();
        $ibu = Domba::factory()->betina()->create();
        $anak = Domba::factory()->anakDari($ayah, $ibu)->create();

        // Act
        $response = $this->actingAs($peternak)->getJson("/api/v1/domba/{$anak->id}/pedigree?arah=leluhur");

        // Assert
        $response->assertStatus(200)
            ->assertJsonPath('data.id', $anak->id);
    }

    public function test_pedigree_leluhur_dengan_foundation_stock(): void
    {
        // Arrange
        $admin = User::factory()->admin()->create();
        $foundation = Domba::factory()->foundation()->create(['tag_id' => 'FOUND']);

        // Act
        $response = $this->actingAs($admin)->getJson("/api/v1/domba/{$foundation->id}/pedigree?arah=leluhur");

        // Assert
        $response->assertStatus(200)
            ->assertJsonPath('data.tag_id', 'FOUND')
            ->assertJsonPath('data.sire', null)
            ->assertJsonPath('data.dam', null);
    }

    public function test_pedigree_keturunan_menampilkan_anak(): void
    {
        // Arrange
        $admin = User::factory()->admin()->create();
        $ayah = Domba::factory()->jantan()->create(['tag_id' => 'AYAH', 'nama' => 'Ayah']);
        $ibu = Domba::factory()->betina()->create(['tag_id' => 'IBU', 'nama' => 'Ibu']);
        $anak1 = Domba::factory()->anakDari($ayah, $ibu)->create(['tag_id' => 'ANAK1', 'nama' => 'Anak 1']);
        $anak2 = Domba::factory()->anakDari($ayah, $ibu)->create(['tag_id' => 'ANAK2', 'nama' => 'Anak 2']);

        // Act
        $response = $this->actingAs($admin)->getJson("/api/v1/domba/{$ayah->id}/pedigree?arah=keturunan");

        // Assert
        $response->assertStatus(200)
            ->assertJsonPath('data.tag_id', 'AYAH');

        $anak = $response->json('data.anak');
        $this->assertCount(2, $anak);
        $this->assertContains('ANAK1', array_column($anak, 'tag_id'));
        $this->assertContains('ANAK2', array_column($anak, 'tag_id'));
    }

    public function test_pedigree_keturunan_dengan_cucu(): void
    {
        // Arrange
        $admin = User::factory()->admin()->create();
        $kakek = Domba::factory()->jantan()->create(['tag_id' => 'KAKEK']);
        $nenek = Domba::factory()->betina()->create();
        $anak = Domba::factory()->jantan()->anakDari($kakek, $nenek)->create(['tag_id' => 'ANAK']);
        $ibu2 = Domba::factory()->betina()->create();
        $cucu = Domba::factory()->anakDari($anak, $ibu2)->create(['tag_id' => 'CUCU']);

        // Act
        $response = $this->actingAs($admin)->getJson("/api/v1/domba/{$kakek->id}/pedigree?arah=keturunan&kedalaman=3");

        // Assert
        $response->assertStatus(200)
            ->assertJsonPath('data.tag_id', 'KAKEK');

        $anakData = $response->json('data.anak');
        $this->assertNotEmpty($anakData);

        // Cek cucu ada di dalam anak
        $anakNode = collect($anakData)->firstWhere('tag_id', 'ANAK');
        $this->assertNotNull($anakNode);
        $this->assertNotEmpty($anakNode['anak']);
        $this->assertContains('CUCU', array_column($anakNode['anak'], 'tag_id'));
    }

    public function test_pedigree_default_arah_adalah_leluhur(): void
    {
        // Arrange
        $admin = User::factory()->admin()->create();
        $ayah = Domba::factory()->jantan()->create();
        $ibu = Domba::factory()->betina()->create();
        $anak = Domba::factory()->anakDari($ayah, $ibu)->create();

        // Act - Tidak mengirim parameter arah
        $response = $this->actingAs($admin)->getJson("/api/v1/domba/{$anak->id}/pedigree");

        // Assert
        $response->assertStatus(200)
            ->assertJsonStructure([
                'data' => [
                    'sire',
                    'dam',
                ],
            ]);
    }

    public function test_pedigree_default_kedalaman_adalah_4(): void
    {
        // Arrange
        $admin = User::factory()->admin()->create();
        $domba = Domba::factory()->create();

        // Act - Tidak mengirim parameter kedalaman
        $response = $this->actingAs($admin)->getJson("/api/v1/domba/{$domba->id}/pedigree");

        // Assert - Berhasil dengan kedalaman default
        $response->assertStatus(200);
    }

    public function test_pedigree_kedalaman_maksimal_6(): void
    {
        // Arrange
        $admin = User::factory()->admin()->create();
        $domba = Domba::factory()->create();

        // Act - Request kedalaman > 6
        $response = $this->actingAs($admin)->getJson("/api/v1/domba/{$domba->id}/pedigree?kedalaman=10");

        // Assert - Tetap berhasil (dibatasi di backend)
        $response->assertStatus(200);
    }

    public function test_pedigree_memiliki_kelengkapan_data_indicator(): void
    {
        // Arrange
        $admin = User::factory()->admin()->create();
        $domba = Domba::factory()->create();

        // Act
        $response = $this->actingAs($admin)->getJson("/api/v1/domba/{$domba->id}/pedigree");

        // Assert
        $response->assertStatus(200)
            ->assertJsonStructure([
                'data' => [
                    'kelengkapan_data',
                ],
            ]);
    }

    public function test_pedigree_proteksi_sql_injection(): void
    {
        // Arrange
        $admin = User::factory()->admin()->create();
        $domba = Domba::factory()->create();

        // Act - Mencoba SQL injection via parameter kedalaman
        $response = $this->actingAs($admin)->getJson("/api/v1/domba/{$domba->id}/pedigree?kedalaman=1'OR'1'='1");

        // Assert - Validation error atau parameter diabaikan
        $response->assertStatus(422);
    }

    public function test_pedigree_arah_harus_valid(): void
    {
        // Arrange
        $admin = User::factory()->admin()->create();
        $domba = Domba::factory()->create();

        // Act
        $response = $this->actingAs($admin)->getJson("/api/v1/domba/{$domba->id}/pedigree?arah=invalid");

        // Assert
        $response->assertStatus(422)
            ->assertJsonValidationErrors(['arah']);
    }

    public function test_pedigree_kedalaman_harus_integer(): void
    {
        // Arrange
        $admin = User::factory()->admin()->create();
        $domba = Domba::factory()->create();

        // Act
        $response = $this->actingAs($admin)->getJson("/api/v1/domba/{$domba->id}/pedigree?kedalaman=abc");

        // Assert
        $response->assertStatus(422)
            ->assertJsonValidationErrors(['kedalaman']);
    }

    public function test_pedigree_kedalaman_minimal_1(): void
    {
        // Arrange
        $admin = User::factory()->admin()->create();
        $domba = Domba::factory()->create();

        // Act
        $response = $this->actingAs($admin)->getJson("/api/v1/domba/{$domba->id}/pedigree?kedalaman=0");

        // Assert
        $response->assertStatus(422)
            ->assertJsonValidationErrors(['kedalaman']);
    }

    public function test_pedigree_domba_tidak_ditemukan_mengembalikan_404(): void
    {
        // Arrange
        $admin = User::factory()->admin()->create();

        // Act
        $response = $this->actingAs($admin)->getJson('/api/v1/domba/999999/pedigree');

        // Assert
        $response->assertStatus(404)
            ->assertJson([
                'success' => false,
                'message' => 'Resource tidak ditemukan',
            ]);
    }

    public function test_unauthenticated_user_tidak_dapat_melihat_pedigree(): void
    {
        // Arrange
        $domba = Domba::factory()->create();

        // Act
        $response = $this->getJson("/api/v1/domba/{$domba->id}/pedigree");

        // Assert
        $response->assertStatus(401);
    }
}
