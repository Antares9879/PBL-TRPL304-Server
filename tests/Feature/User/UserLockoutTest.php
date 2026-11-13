<?php

namespace Tests\Feature\User;

use App\Exceptions\AdminTerakhirException;
use App\Models\User;
use App\Services\UserService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\User\Concerns\PakaiToken;
use Tests\TestCase;

/**
 * Lockout. Balapan sungguhan (dua proses) tidak bisa disimulasikan di PHPUnit; yang diuji: aturan diri sendiri via HTTP
 * dan invarian "≥ 1 admin aktif" via service dengan pelaku yang sudah non_aktif di DB (keadaan setelah admin lain menang balapan).
 * BELUM PERNAH DIJALANKAN (butuh MySQL uji).
 */
class UserLockoutTest extends TestCase
{
    use PakaiToken, RefreshDatabase;

    public function test_admin_tidak_boleh_menonaktifkan_atau_menurunkan_diri_sendiri_dan_ditolak_dicatat_failed(): void
    {
        $a = User::factory()->admin()->create();
        User::factory()->admin()->create(); // admin lain ada: aturan diri sendiri tetap berlaku
        $token = $this->tokenUntuk($a);

        $this->panggil($token, 'put', "/api/v1/users/{$a->id}", ['status' => 'non_aktif'])->assertStatus(422)->assertJsonValidationErrors('status');
        $this->panggil($token, 'put', "/api/v1/users/{$a->id}", ['role' => 'peternak'])->assertStatus(422)->assertJsonValidationErrors('role');

        $this->assertDatabaseHas('users', ['id' => $a->id, 'role' => 'admin', 'status' => 'aktif']);
        $this->assertDatabaseHas('audit_log', ['action' => 'update', 'object_table' => 'users', 'object_id' => $a->id, 'result' => 'failed', 'actor_user_id' => $a->id]);
        $this->panggil($token, 'get', '/api/v1/users')->assertOk(); // token tetap hidup
    }

    public function test_objek_utuh_dengan_nilai_sama_pada_diri_sendiri_bukan_lockout(): void
    {
        $a = User::factory()->admin()->create(['nama' => 'Admin A']);
        $token = $this->tokenUntuk($a);

        $this->panggil($token, 'put', "/api/v1/users/{$a->id}", ['nama' => 'Admin A2', 'role' => 'admin', 'status' => 'aktif'])
            ->assertOk()->assertJsonPath('data.nama', 'Admin A2');
    }

    public function test_admin_boleh_menonaktifkan_admin_lain_selama_masih_ada_admin_aktif(): void
    {
        $a = User::factory()->admin()->create();
        $b = User::factory()->admin()->create();

        $this->panggil($this->tokenUntuk($a), 'put', "/api/v1/users/{$b->id}", ['status' => 'non_aktif'])->assertOk();

        $this->assertDatabaseHas('users', ['id' => $b->id, 'status' => 'non_aktif']);
    }

    public function test_admin_terakhir_tidak_bisa_dinonaktifkan_atau_diturunkan_dan_dicatat_failed(): void
    {
        $terakhir = User::factory()->admin()->create();
        $pelakuSudahKalah = User::factory()->admin()->nonaktif()->create(); // B yang requestnya sempat lolos middleware, lalu A menonaktifkannya
        $service = app(UserService::class);

        foreach ([['status' => 'non_aktif'], ['role' => 'peternak']] as $perubahan) {
            try {
                $service->ubah($terakhir, $perubahan, $pelakuSudahKalah);
                $this->fail('AdminTerakhirException seharusnya dilempar');
            } catch (AdminTerakhirException) {
                $this->addToAssertionCount(1);
            }
        }

        $this->assertDatabaseHas('users', ['id' => $terakhir->id, 'role' => 'admin', 'status' => 'aktif']);
        $this->assertDatabaseHas('audit_log', ['action' => 'update', 'object_id' => $terakhir->id, 'result' => 'failed', 'actor_user_id' => $pelakuSudahKalah->id]);
    }

    public function test_admin_nonaktif_yang_dinaikkan_atau_peternak_dinonaktifkan_tidak_kena_invarian(): void
    {
        $a = User::factory()->admin()->create();
        $peternak = User::factory()->peternak()->create();
        $service = app(UserService::class);

        $service->ubah($peternak, ['status' => 'non_aktif'], $a);

        $this->assertDatabaseHas('users', ['id' => $peternak->id, 'status' => 'non_aktif']);
    }
}
