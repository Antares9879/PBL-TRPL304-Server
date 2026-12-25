<?php

namespace Tests\Feature\Domba;

use App\Enums\StatusDomba;
use App\Enums\StatusVerifikasi;
use App\Enums\SumberEntri;
use App\Models\Domba;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DombaCrudTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_dapat_melihat_daftar_domba(): void
    {
        // Arrange
        $admin = User::factory()->admin()->create();
        Domba::factory()->count(5)->create();

        // Act
        $response = $this->actingAs($admin)->getJson('/api/v1/domba');

        // Assert
        $response->assertStatus(200)
            ->assertJsonStructure([
                'success',
                'data' => [
                    '*' => [
                        'id',
                        'tag_id',
                        'nama',
                        'jenis_kelamin',
                        'status',
                        'status_verifikasi',
                    ],
                ],
                'meta' => [
                    'next_cursor',
                    'has_more',
                ],
            ])
            ->assertJson(['success' => true])
            ->assertJsonCount(5, 'data');
    }

    public function test_peternak_dapat_melihat_daftar_domba(): void
    {
        // Arrange
        $peternak = User::factory()->peternak()->create();
        Domba::factory()->count(3)->create();

        // Act
        $response = $this->actingAs($peternak)->getJson('/api/v1/domba');

        // Assert
        $response->assertStatus(200)
            ->assertJsonCount(3, 'data');
    }

    public function test_daftar_domba_dapat_difilter_berdasarkan_status(): void
    {
        // Arrange
        $admin = User::factory()->admin()->create();
        Domba::factory()->count(2)->create(['status' => StatusDomba::Aktif]);
        Domba::factory()->count(3)->breedingStock()->create();

        // Act
        $response = $this->actingAs($admin)->getJson('/api/v1/domba?status=breeding_stock');

        // Assert
        $response->assertStatus(200)
            ->assertJsonCount(3, 'data');
    }

    public function test_daftar_domba_dapat_difilter_berdasarkan_jenis_kelamin(): void
    {
        // Arrange
        $admin = User::factory()->admin()->create();
        Domba::factory()->jantan()->count(2)->create();
        Domba::factory()->betina()->count(3)->create();

        // Act
        $response = $this->actingAs($admin)->getJson('/api/v1/domba?jenis_kelamin=jantan');

        // Assert
        $response->assertStatus(200)
            ->assertJsonCount(2, 'data');
    }

    public function test_daftar_domba_dapat_dicari_berdasarkan_tag_id(): void
    {
        // Arrange
        $admin = User::factory()->admin()->create();
        Domba::factory()->create(['tag_id' => 'DMB-12345']);
        Domba::factory()->count(3)->create();

        // Act
        $response = $this->actingAs($admin)->getJson('/api/v1/domba?search=DMB-12345');

        // Assert
        $response->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.tag_id', 'DMB-12345');
    }

    public function test_daftar_domba_dapat_dicari_berdasarkan_nama(): void
    {
        // Arrange
        $admin = User::factory()->admin()->create();
        Domba::factory()->create(['nama' => 'Si Keren']);
        Domba::factory()->count(3)->create();

        // Act
        $response = $this->actingAs($admin)->getJson('/api/v1/domba?search=Keren');

        // Assert
        $response->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.nama', 'Si Keren');
    }

    public function test_pencarian_tanda_persen_hanya_mencocokkan_tanda_persen_literal(): void
    {
        // Arrange
        $admin = User::factory()->admin()->create();
        Domba::factory()->create(['tag_id' => 'DMB-%-01', 'nama' => 'Target persen']);
        Domba::factory()->create(['tag_id' => 'DMB-A-01', 'nama' => 'Tanpa simbol']);

        // Act
        $response = $this->actingAs($admin)->getJson('/api/v1/domba?search=%25');

        // Assert
        $response->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.tag_id', 'DMB-%-01');
    }

    public function test_pencarian_garis_bawah_hanya_mencocokkan_garis_bawah_literal(): void
    {
        // Arrange
        $admin = User::factory()->admin()->create();
        Domba::factory()->create(['tag_id' => 'DMB_01', 'nama' => 'Target garis bawah']);
        Domba::factory()->create(['tag_id' => 'DMBA01', 'nama' => 'Tanpa simbol']);

        // Act
        $response = $this->actingAs($admin)->getJson('/api/v1/domba?search=_');

        // Assert
        $response->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.tag_id', 'DMB_01');
    }

    public function test_daftar_domba_mendukung_cursor_pagination(): void
    {
        // Arrange
        $admin = User::factory()->admin()->create();
        Domba::factory()->count(25)->create();

        // Act - Ambil halaman pertama
        $response = $this->actingAs($admin)->getJson('/api/v1/domba?limit=10');

        // Assert
        $response->assertStatus(200)
            ->assertJsonCount(10, 'data')
            ->assertJsonPath('meta.has_more', true);

        $nextCursor = $response->json('meta.next_cursor');
        $this->assertNotNull($nextCursor);

        // Act - Ambil halaman kedua
        $response2 = $this->actingAs($admin)->getJson("/api/v1/domba?limit=10&cursor={$nextCursor}");

        // Assert
        $response2->assertStatus(200)
            ->assertJsonCount(10, 'data');
    }

    public function test_admin_dapat_melihat_detail_domba(): void
    {
        // Arrange
        $admin = User::factory()->admin()->create();
        $domba = Domba::factory()->create([
            'tag_id' => 'DMB-99999',
            'nama' => 'Domba Test',
        ]);

        // Act
        $response = $this->actingAs($admin)->getJson("/api/v1/domba/{$domba->id}");

        // Assert
        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'data' => [
                    'id' => $domba->id,
                    'tag_id' => 'DMB-99999',
                    'nama' => 'Domba Test',
                ],
            ]);
    }

    public function test_detail_domba_tidak_ditemukan_mengembalikan_404(): void
    {
        // Arrange
        $admin = User::factory()->admin()->create();

        // Act
        $response = $this->actingAs($admin)->getJson('/api/v1/domba/999999');

        // Assert
        $response->assertStatus(404)
            ->assertJson([
                'success' => false,
                'message' => 'Resource tidak ditemukan',
            ]);
    }

    public function test_peternak_dapat_membuat_domba_baru(): void
    {
        // Arrange
        $peternak = User::factory()->peternak()->create();

        // Act
        $response = $this->actingAs($peternak)->postJson('/api/v1/domba', [
            'tag_id' => 'TEST-001',
            'nama' => 'Domba Baru',
            'jenis_kelamin' => 'jantan',
            'tanggal_lahir' => '2023-01-15',
            'ras' => 'Garut',
            'kandang' => 'Kandang A',
        ]);

        // Assert
        $response->assertStatus(201)
            ->assertJson([
                'success' => true,
                'data' => [
                    'tag_id' => 'TEST-001',
                    'nama' => 'Domba Baru',
                    'status' => 'aktif',
                    'status_verifikasi' => 'pending',
                    'sumber_entri' => 'peternak',
                ],
            ]);

        $this->assertDatabaseHas('domba', [
            'tag_id' => 'TEST-001',
            'nama' => 'Domba Baru',
            'status_verifikasi' => StatusVerifikasi::Pending->value,
        ]);
    }

    public function test_admin_dapat_membuat_domba_baru(): void
    {
        // Arrange
        $admin = User::factory()->admin()->create();

        // Act
        $response = $this->actingAs($admin)->postJson('/api/v1/domba', [
            'tag_id' => 'DMB-12345',
            'nama' => 'Domba Admin',
            'jenis_kelamin' => 'betina',
            'tanggal_lahir' => '2023-06-01',
            'ras' => 'Dorper',
            'kandang' => 'Kandang B',
        ]);

        // Assert
        $response->assertStatus(201)
            ->assertJson([
                'success' => true,
                'data' => [
                    'sumber_entri' => 'admin',
                    'status_verifikasi' => 'pending',
                ],
            ]);
    }

    public function test_admin_dapat_membuat_domba_baru_dengan_sire_dan_dam(): void
    {
        // Arrange
        $admin = User::factory()->admin()->create();
        $sire = Domba::factory()->jantan()->create();
        $dam = Domba::factory()->betina()->create();

        // Act
        $response = $this->actingAs($admin)->postJson('/api/v1/domba', [
            'tag_id' => 'DMB-WITH-PARENTS',
            'nama' => 'Domba dengan induk',
            'jenis_kelamin' => 'betina',
            'sire_id' => $sire->id,
            'dam_id' => $dam->id,
        ]);

        // Assert
        $response->assertCreated()
            ->assertJsonPath('data.sire_id', $sire->id)
            ->assertJsonPath('data.dam_id', $dam->id);

        $this->assertDatabaseHas('domba', [
            'tag_id' => 'DMB-WITH-PARENTS',
            'sire_id' => $sire->id,
            'dam_id' => $dam->id,
        ]);
    }

    public function test_peternak_tidak_dapat_menetapkan_sire_dan_dam_saat_membuat_domba(): void
    {
        // Arrange
        $peternak = User::factory()->peternak()->create();
        $sire = Domba::factory()->jantan()->create();
        $dam = Domba::factory()->betina()->create();

        // Act
        $response = $this->actingAs($peternak)->postJson('/api/v1/domba', [
            'tag_id' => 'DMB-PETERNAK-PARENTS',
            'jenis_kelamin' => 'betina',
            'sire_id' => $sire->id,
            'dam_id' => $dam->id,
        ]);

        // Assert
        $response->assertUnprocessable();
        $this->assertDatabaseMissing('domba', [
            'tag_id' => 'DMB-PETERNAK-PARENTS',
        ]);
    }

    public function test_pembuatan_domba_dicatat_di_audit_log(): void
    {
        // Arrange
        $admin = User::factory()->admin()->create();

        // Act
        $response = $this->actingAs($admin)->postJson('/api/v1/domba', [
            'tag_id' => 'LOG-TEST',
            'nama' => 'Domba Log',
            'jenis_kelamin' => 'jantan',
        ]);

        // Assert
        $dombaId = $response->json('data.id');
        $this->assertDatabaseHas('audit_log', [
            'action' => 'create',
            'object_table' => 'domba',
            'object_id' => $dombaId,
            'actor_user_id' => $admin->id,
        ]);
    }

    public function test_tag_id_harus_unik(): void
    {
        // Arrange
        $peternak = User::factory()->peternak()->create();
        Domba::factory()->create(['tag_id' => 'DMB-DUPLIKAT']);

        // Act
        $response = $this->actingAs($peternak)->postJson('/api/v1/domba', [
            'tag_id' => 'DMB-DUPLIKAT',
            'nama' => 'Domba Duplikat',
            'jenis_kelamin' => 'jantan',
        ]);

        // Assert
        $response->assertStatus(422)
            ->assertJsonValidationErrors(['tag_id']);
    }

    public function test_tag_id_wajib_diisi(): void
    {
        // Arrange
        $peternak = User::factory()->peternak()->create();

        // Act
        $response = $this->actingAs($peternak)->postJson('/api/v1/domba', [
            'nama' => 'Tanpa Tag',
            'jenis_kelamin' => 'jantan',
        ]);

        // Assert
        $response->assertStatus(422)
            ->assertJsonValidationErrors(['tag_id']);
    }

    public function test_jenis_kelamin_wajib_diisi(): void
    {
        // Arrange
        $peternak = User::factory()->peternak()->create();

        // Act
        $response = $this->actingAs($peternak)->postJson('/api/v1/domba', [
            'tag_id' => 'TEST-002',
            'nama' => 'Tanpa Gender',
        ]);

        // Assert
        $response->assertStatus(422)
            ->assertJsonValidationErrors(['jenis_kelamin']);
    }

    public function test_jenis_kelamin_harus_valid(): void
    {
        // Arrange
        $peternak = User::factory()->peternak()->create();

        // Act
        $response = $this->actingAs($peternak)->postJson('/api/v1/domba', [
            'tag_id' => 'TEST-003',
            'jenis_kelamin' => 'invalid',
        ]);

        // Assert
        $response->assertStatus(422)
            ->assertJsonValidationErrors(['jenis_kelamin']);
    }

    public function test_admin_dapat_mengupdate_domba(): void
    {
        // Arrange
        $admin = User::factory()->admin()->create();
        $domba = Domba::factory()->create([
            'nama' => 'Nama Lama',
            'kandang' => 'Kandang A',
        ]);

        // Act
        $response = $this->actingAs($admin)->putJson("/api/v1/domba/{$domba->id}", [
            'nama' => 'Nama Baru',
            'kandang' => 'Kandang B',
        ]);

        // Assert
        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'data' => [
                    'nama' => 'Nama Baru',
                    'kandang' => 'Kandang B',
                ],
            ]);

        $this->assertDatabaseHas('domba', [
            'id' => $domba->id,
            'nama' => 'Nama Baru',
            'kandang' => 'Kandang B',
        ]);
    }

    public function test_admin_dapat_mengupdate_domba_tanpa_field_nama(): void
    {
        // Arrange
        $admin = User::factory()->admin()->create();
        $domba = Domba::factory()->create([
            'nama' => 'Nama Lama',
            'kandang' => 'Kandang A',
        ]);

        // Act
        $response = $this->actingAs($admin)->putJson("/api/v1/domba/{$domba->id}", [
            'kandang' => 'Kandang B',
        ]);

        // Assert
        $response->assertOk()
            ->assertJsonPath('data.nama', 'Nama Lama')
            ->assertJsonPath('data.kandang', 'Kandang B');

        $this->assertDatabaseHas('domba', [
            'id' => $domba->id,
            'nama' => 'Nama Lama',
            'kandang' => 'Kandang B',
        ]);
    }

    public function test_admin_dapat_mengupdate_sire_id_dan_dam_id(): void
    {
        // Arrange
        $admin = User::factory()->admin()->create();
        $sire = Domba::factory()->jantan()->create();
        $dam = Domba::factory()->betina()->create();
        $domba = Domba::factory()->create();

        // Act
        $response = $this->actingAs($admin)->putJson("/api/v1/domba/{$domba->id}", [
            'sire_id' => $sire->id,
            'dam_id' => $dam->id,
        ]);

        // Assert
        $response->assertStatus(200)
            ->assertJsonPath('data.sire_id', $sire->id)
            ->assertJsonPath('data.dam_id', $dam->id);
    }

    public function test_admin_dapat_mengubah_domba_menjadi_foundation_stock(): void
    {
        // Arrange
        $admin = User::factory()->admin()->create();
        $domba = Domba::factory()->create([
            'is_foundation_stock' => false,
            'sire_id' => null,
            'dam_id' => null,
        ]);

        // Act
        $response = $this->actingAs($admin)->putJson("/api/v1/domba/{$domba->id}", [
            'is_foundation_stock' => true,
        ]);

        // Assert
        $response->assertOk()
            ->assertJsonPath('data.is_foundation_stock', true);

        $this->assertDatabaseHas('domba', [
            'id' => $domba->id,
            'is_foundation_stock' => true,
        ]);
    }

    public function test_admin_dapat_mematikan_flag_foundation_stock(): void
    {
        // Arrange
        $admin = User::factory()->admin()->create();
        $domba = Domba::factory()->foundation()->create();

        // Act
        $response = $this->actingAs($admin)->putJson("/api/v1/domba/{$domba->id}", [
            'is_foundation_stock' => false,
        ]);

        // Assert
        $response->assertOk()
            ->assertJsonPath('data.is_foundation_stock', false);

        $this->assertDatabaseHas('domba', [
            'id' => $domba->id,
            'is_foundation_stock' => false,
        ]);
    }

    public function test_update_menolak_foundation_stock_yang_memiliki_tetua(): void
    {
        // Arrange
        $admin = User::factory()->admin()->create();
        $sire = Domba::factory()->jantan()->create();
        $dam = Domba::factory()->betina()->create();
        $domba = Domba::factory()->create([
            'is_foundation_stock' => false,
            'sire_id' => null,
            'dam_id' => null,
        ]);

        // Act
        $response = $this->actingAs($admin)->putJson("/api/v1/domba/{$domba->id}", [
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
            'is_foundation_stock' => false,
            'sire_id' => null,
            'dam_id' => null,
        ]);
    }

    public function test_update_menolak_siklus_silsilah(): void
    {
        // Arrange
        $admin = User::factory()->admin()->create();
        $orangTua = Domba::factory()->jantan()->create();
        $anak = Domba::factory()->betina()->anakDari($orangTua, null)->create();

        // Act
        $response = $this->actingAs($admin)->putJson("/api/v1/domba/{$orangTua->id}", [
            'dam_id' => $anak->id,
        ]);

        // Assert
        $response->assertUnprocessable()
            ->assertJsonValidationErrors('dam_id')
            ->assertJsonPath('errors.dam_id.0', 'Tetua tidak boleh menjadi keturunan dari domba ini.');

        $this->assertDatabaseHas('domba', [
            'id' => $orangTua->id,
            'sire_id' => null,
            'dam_id' => null,
        ]);
    }

    public function test_update_menolak_perubahan_induk_domba_kelahiran_tercatat(): void
    {
        // Arrange
        $admin = User::factory()->admin()->create();
        $sireLama = Domba::factory()->jantan()->create();
        $damLama = Domba::factory()->betina()->create();
        $sireBaru = Domba::factory()->jantan()->create();
        $domba = Domba::factory()->create([
            'sumber_entri' => SumberEntri::KelahiranTercatat,
            'sire_id' => $sireLama->id,
            'dam_id' => $damLama->id,
            'is_foundation_stock' => false,
        ]);

        // Act
        $response = $this->actingAs($admin)->putJson("/api/v1/domba/{$domba->id}", [
            'sire_id' => $sireBaru->id,
        ]);

        // Assert
        $response->assertUnprocessable()
            ->assertJsonValidationErrors('sire_id')
            ->assertJsonPath('errors.sire_id.0', 'Tetua domba kelahiran tercatat tidak dapat diubah.');

        $this->assertDatabaseHas('domba', [
            'id' => $domba->id,
            'sire_id' => $sireLama->id,
            'dam_id' => $damLama->id,
        ]);
    }

    public function test_update_menolak_tetua_dengan_jenis_kelamin_yang_salah(): void
    {
        // Arrange
        $admin = User::factory()->admin()->create();
        $sire = Domba::factory()->betina()->create();
        $dam = Domba::factory()->jantan()->create();
        $domba = Domba::factory()->create();

        // Act
        $response = $this->actingAs($admin)->putJson("/api/v1/domba/{$domba->id}", [
            'sire_id' => $sire->id,
            'dam_id' => $dam->id,
        ]);

        // Assert
        $response->assertStatus(422)
            ->assertJsonValidationErrors(['sire_id', 'dam_id'])
            ->assertJsonPath('errors.sire_id.0', 'sire_id harus individu berjenis kelamin jantan yang terdaftar.')
            ->assertJsonPath('errors.dam_id.0', 'dam_id harus individu berjenis kelamin betina yang terdaftar.');
        $this->assertDatabaseMissing('audit_log', [
            'action' => 'update',
            'object_table' => 'domba',
            'object_id' => $domba->id,
        ]);
    }

    public function test_update_menolak_domba_sebagai_sire_dirinya_sendiri(): void
    {
        // Arrange
        $admin = User::factory()->admin()->create();
        $domba = Domba::factory()->jantan()->create();

        // Act
        $response = $this->actingAs($admin)->putJson("/api/v1/domba/{$domba->id}", [
            'sire_id' => $domba->id,
        ]);

        // Assert
        $response->assertStatus(422)
            ->assertJsonValidationErrors('sire_id')
            ->assertJsonPath('errors.sire_id.0', 'sire_id tidak boleh merujuk ke domba itu sendiri.');
        $this->assertDatabaseMissing('audit_log', [
            'action' => 'update',
            'object_table' => 'domba',
            'object_id' => $domba->id,
        ]);
    }

    public function test_update_menolak_domba_sebagai_dam_dirinya_sendiri(): void
    {
        // Arrange
        $admin = User::factory()->admin()->create();
        $domba = Domba::factory()->betina()->create();

        // Act
        $response = $this->actingAs($admin)->putJson("/api/v1/domba/{$domba->id}", [
            'dam_id' => $domba->id,
        ]);

        // Assert
        $response->assertStatus(422)
            ->assertJsonValidationErrors('dam_id')
            ->assertJsonPath('errors.dam_id.0', 'dam_id tidak boleh merujuk ke domba itu sendiri.');
        $this->assertDatabaseMissing('audit_log', [
            'action' => 'update',
            'object_table' => 'domba',
            'object_id' => $domba->id,
        ]);
    }

    public function test_admin_dapat_mengubah_status_domba(): void
    {
        // Arrange
        $admin = User::factory()->admin()->create();
        $domba = Domba::factory()->create(['status' => StatusDomba::Aktif]);

        // Act
        $response = $this->actingAs($admin)->putJson("/api/v1/domba/{$domba->id}", [
            'status' => StatusDomba::NonAktif->value,
        ]);

        // Assert
        $response->assertOk()
            ->assertJsonPath('data.status', StatusDomba::NonAktif->value);

        $this->assertDatabaseHas('domba', [
            'id' => $domba->id,
            'status' => StatusDomba::NonAktif->value,
        ]);
    }

    public function test_update_domba_menolak_field_tidak_dikenal_dan_tidak_mencatat_sukses(): void
    {
        // Arrange
        $admin = User::factory()->admin()->create();
        $domba = Domba::factory()->create(['nama' => 'Nama Lama']);

        // Act
        $response = $this->actingAs($admin)->putJson("/api/v1/domba/{$domba->id}", [
            'sheep_name' => 'Nama Baru',
        ]);

        // Assert
        $response->assertUnprocessable()
            ->assertJsonPath('success', false);

        $this->assertDatabaseHas('domba', [
            'id' => $domba->id,
            'nama' => 'Nama Lama',
        ]);
        $this->assertDatabaseMissing('audit_log', [
            'action' => 'update',
            'object_table' => 'domba',
            'object_id' => $domba->id,
        ]);
    }

    public function test_update_domba_menolak_payload_kosong_dan_tidak_mencatat_sukses(): void
    {
        // Arrange
        $admin = User::factory()->admin()->create();
        $domba = Domba::factory()->create();

        // Act
        $response = $this->actingAs($admin)->putJson("/api/v1/domba/{$domba->id}", []);

        // Assert
        $response->assertUnprocessable()
            ->assertJsonPath('success', false);

        $this->assertDatabaseMissing('audit_log', [
            'action' => 'update',
            'object_table' => 'domba',
            'object_id' => $domba->id,
        ]);
    }

    public function test_update_domba_dicatat_di_audit_log(): void
    {
        // Arrange
        $admin = User::factory()->admin()->create();
        $domba = Domba::factory()->create(['nama' => 'Lama']);

        // Act
        $this->actingAs($admin)->putJson("/api/v1/domba/{$domba->id}", [
            'nama' => 'Baru',
        ]);

        // Assert
        $this->assertDatabaseHas('audit_log', [
            'action' => 'update',
            'object_table' => 'domba',
            'object_id' => $domba->id,
            'actor_user_id' => $admin->id,
        ]);
    }

    public function test_peternak_tidak_dapat_mengupdate_domba(): void
    {
        // Arrange
        $peternak = User::factory()->peternak()->create();
        $domba = Domba::factory()->create();

        // Act
        $response = $this->actingAs($peternak)->putJson("/api/v1/domba/{$domba->id}", [
            'nama' => 'Update Ditolak',
        ]);

        // Assert
        $response->assertStatus(403);
    }

    public function test_update_domba_tidak_ditemukan_mengembalikan_404(): void
    {
        // Arrange
        $admin = User::factory()->admin()->create();

        // Act
        $response = $this->actingAs($admin)->putJson('/api/v1/domba/999999', [
            'nama' => 'Tidak Ada',
        ]);

        // Assert
        $response->assertStatus(404)
            ->assertJson([
                'success' => false,
                'message' => 'Resource tidak ditemukan',
            ]);
    }

    public function test_unauthenticated_user_tidak_dapat_mengakses_daftar_domba(): void
    {
        // Act
        $response = $this->getJson('/api/v1/domba');

        // Assert
        $response->assertStatus(401);
    }

    public function test_unauthenticated_user_tidak_dapat_membuat_domba(): void
    {
        // Act
        $response = $this->postJson('/api/v1/domba', [
            'tag_id' => 'TEST-999',
            'jenis_kelamin' => 'jantan',
        ]);

        // Assert
        $response->assertStatus(401);
    }
}
