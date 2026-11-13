<?php

namespace Tests\Feature\User;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\User\Concerns\PakaiToken;
use Tests\TestCase;

/** Penonaktifan akun: login ditolak, token dicabut/ditolak. BELUM PERNAH DIJALANKAN (butuh MySQL uji). */
class UserNonaktifTest extends TestCase
{
    use PakaiToken, RefreshDatabase;

    private string $tokenAdmin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tokenAdmin = $this->tokenUntuk(User::factory()->admin()->create());
    }

    public function test_penonaktifan_mencabut_semua_token_dan_token_lama_ditolak(): void
    {
        $t = User::factory()->peternak()->create();
        $tokenA = $this->tokenUntuk($t);
        $this->tokenUntuk($t);
        $this->assertSame(2, DB::table('personal_access_tokens')->where('tokenable_id', $t->id)->count());
        $this->panggil($tokenA, 'get', '/api/v1/auth/me')->assertOk();

        $this->panggil($this->tokenAdmin, 'put', "/api/v1/users/{$t->id}", ['status' => 'non_aktif'])
            ->assertOk()->assertJsonPath('data.status', 'non_aktif');

        $this->assertSame(0, DB::table('personal_access_tokens')->where('tokenable_id', $t->id)->count());
        $this->panggil($tokenA, 'get', '/api/v1/auth/me')->assertStatus(401);
        $this->assertDatabaseHas('audit_log', ['action' => 'deactivate', 'object_table' => 'users', 'object_id' => $t->id, 'result' => 'success']);
    }

    public function test_login_akun_nonaktif_403_setelah_password_benar_dan_password_salah_tetap_401(): void
    {
        $t = User::factory()->peternak()->nonaktif()->create(['email' => 'off@x.test']);

        $this->panggil(null, 'post', '/api/v1/auth/login', ['email' => 'off@x.test', 'password' => 'password'])
            ->assertStatus(403)->assertJsonPath('success', false)->assertJsonPath('message', 'Akun dinonaktifkan');
        $this->panggil(null, 'post', '/api/v1/auth/login', ['email' => 'off@x.test', 'password' => 'salah-total'])
            ->assertStatus(401)->assertJsonPath('message', 'Kredensial tidak valid');

        $this->assertSame(0, DB::table('personal_access_tokens')->where('tokenable_id', $t->id)->count());
        $audit = AuditLog::query()->where(['action' => 'login_failed', 'object_id' => $t->id])->orderByDesc('id')->get()
            ->first(fn (AuditLog $a): bool => ($a->detail['alasan'] ?? null) === 'akun_nonaktif');
        $this->assertNotNull($audit);
        $this->assertSame('failed', $audit->result);
    }

    public function test_token_beredar_milik_akun_yang_dinonaktifkan_di_luar_aplikasi_ditolak_401(): void
    {
        $t = User::factory()->peternak()->create();
        $token = $this->tokenUntuk($t);
        DB::table('users')->where('id', $t->id)->update(['status' => 'non_aktif']); // mis. diubah DBA; token tidak tercabut

        $this->panggil($token, 'get', '/api/v1/auth/me')->assertStatus(401)->assertJsonPath('message', 'Akun dinonaktifkan');
        $this->panggil($token, 'post', '/api/v1/auth/logout')->assertStatus(401);
    }

    public function test_reaktivasi_tidak_membuat_token_baru_dan_login_kembali_normal(): void
    {
        $t = User::factory()->peternak()->nonaktif()->create(['email' => 'on@x.test']);

        $this->panggil($this->tokenAdmin, 'put', "/api/v1/users/{$t->id}", ['status' => 'aktif'])->assertOk()->assertJsonPath('data.status', 'aktif');

        $this->assertDatabaseHas('audit_log', ['action' => 'activate', 'object_id' => $t->id]);
        $this->assertSame(0, DB::table('personal_access_tokens')->where('tokenable_id', $t->id)->count()); // reaktivasi tidak membuat token
        $this->panggil(null, 'post', '/api/v1/auth/login', ['email' => 'on@x.test', 'password' => 'password'])
            ->assertOk()->assertJsonStructure(['data' => ['token', 'user']]);
    }

    public function test_respons_login_dan_me_tidak_berubah_bentuk(): void
    {
        $u = User::factory()->peternak()->create(['email' => 'cek@x.test']);

        $login = $this->panggil(null, 'post', '/api/v1/auth/login', ['email' => 'cek@x.test', 'password' => 'password'])->assertOk();
        $this->assertSame(['id', 'nama', 'email', 'role', 'kandang_tugas'], array_keys($login->json('data.user')));
        $this->panggil($login->json('data.token'), 'get', '/api/v1/auth/me')->assertOk();
    }
}
