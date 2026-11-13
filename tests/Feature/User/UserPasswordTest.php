<?php

namespace Tests\Feature\User;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\Feature\User\Concerns\PakaiToken;
use Tests\TestCase;

/** Reset password (admin) dan ganti password (mandiri). BELUM PERNAH DIJALANKAN (butuh MySQL uji). */
class UserPasswordTest extends TestCase
{
    use PakaiToken, RefreshDatabase;

    public function test_admin_reset_password_mencabut_token_target_bukan_token_admin_dan_tidak_bocor(): void
    {
        $admin = User::factory()->admin()->create();
        $t = User::factory()->peternak()->create(['email' => 'p@x.test']);
        $tokenAdmin = $this->tokenUntuk($admin);
        $tokenT = $this->tokenUntuk($t);

        $res = $this->panggil($tokenAdmin, 'post', "/api/v1/users/{$t->id}/reset-password", ['password' => 'Baru12345'])->assertOk();

        $this->assertStringNotContainsString('Baru12345', $res->getContent());
        $this->panggil($tokenT, 'get', '/api/v1/auth/me')->assertStatus(401);
        $this->panggil($tokenAdmin, 'get', '/api/v1/users')->assertOk();
        $this->panggil(null, 'post', '/api/v1/auth/login', ['email' => 'p@x.test', 'password' => 'Baru12345'])->assertOk();
        $this->panggil(null, 'post', '/api/v1/auth/login', ['email' => 'p@x.test', 'password' => 'password'])->assertStatus(401);

        $audit = AuditLog::query()->where(['action' => 'reset_password', 'object_id' => $t->id])->firstOrFail();
        $this->assertSame($admin->id, $audit->actor_user_id);
        $this->assertStringNotContainsString('Baru12345', json_encode($audit->detail));
    }

    public function test_reset_password_diri_sendiri_dan_password_lemah_ditolak(): void
    {
        $admin = User::factory()->admin()->create();
        $t = User::factory()->create();
        $token = $this->tokenUntuk($admin);

        $this->panggil($token, 'post', "/api/v1/users/{$admin->id}/reset-password", ['password' => 'Baru12345'])->assertStatus(422)->assertJsonValidationErrors('password');
        $this->panggil($token, 'post', "/api/v1/users/{$t->id}/reset-password", ['password' => 'lemah'])->assertStatus(422)->assertJsonValidationErrors('password');
        $this->panggil($token, 'post', "/api/v1/users/{$t->id}/reset-password", [])->assertStatus(422)->assertJsonValidationErrors('password');
    }

    public function test_ganti_password_sukses_mencabut_token_lain_dan_mempertahankan_token_saat_ini(): void
    {
        $u = User::factory()->peternak()->create(['email' => 'g@x.test']);
        $tokenIni = $this->tokenUntuk($u);
        $tokenLain = $this->tokenUntuk($u);

        $res = $this->panggil($tokenIni, 'post', '/api/v1/auth/change-password', ['password_lama' => 'password', 'password_baru' => 'Baru12345'])->assertOk();

        $this->assertStringNotContainsString('Baru12345', $res->getContent());
        $this->assertTrue(Hash::check('Baru12345', DB::table('users')->where('id', $u->id)->value('password')));
        $this->panggil($tokenIni, 'get', '/api/v1/auth/me')->assertOk();
        $this->panggil($tokenLain, 'get', '/api/v1/auth/me')->assertStatus(401);
        $this->assertSame(1, DB::table('personal_access_tokens')->where('tokenable_id', $u->id)->count());

        $audit = AuditLog::query()->where(['action' => 'change_password', 'object_id' => $u->id, 'result' => 'success'])->firstOrFail();
        $this->assertStringNotContainsString('Baru12345', json_encode($audit->detail));
    }

    public function test_ganti_password_lama_salah_baru_sama_atau_lemah_ditolak_dan_password_tetap(): void
    {
        $u = User::factory()->peternak()->create();
        $hash = $u->password;
        $token = $this->tokenUntuk($u);
        $url = '/api/v1/auth/change-password';

        $this->panggil($token, 'post', $url, ['password_lama' => 'salah', 'password_baru' => 'Baru12345'])->assertStatus(422)->assertJsonValidationErrors('password_lama');
        $this->panggil($token, 'post', $url, ['password_lama' => 'password', 'password_baru' => 'password'])->assertStatus(422)->assertJsonValidationErrors('password_baru');
        $this->panggil($token, 'post', $url, ['password_lama' => 'password', 'password_baru' => 'lemah'])->assertStatus(422)->assertJsonValidationErrors('password_baru');
        $this->panggil($token, 'post', $url, ['password_baru' => 'Baru12345'])->assertStatus(422)->assertJsonValidationErrors('password_lama');

        $this->assertSame($hash, DB::table('users')->where('id', $u->id)->value('password'));
        $this->assertDatabaseHas('audit_log', ['action' => 'change_password', 'object_id' => $u->id, 'result' => 'failed']);
    }

    public function test_ganti_password_tanpa_token_401_dan_dibatasi_laju(): void
    {
        $this->panggil(null, 'post', '/api/v1/auth/change-password', ['password_lama' => 'a', 'password_baru' => 'Baru12345'])->assertStatus(401);

        $token = $this->tokenUntuk(User::factory()->create());
        for ($i = 0; $i < 5; $i++) {
            $this->panggil($token, 'post', '/api/v1/auth/change-password', ['password_lama' => 'salah', 'password_baru' => 'Baru12345'])->assertStatus(422);
        }
        $this->panggil($token, 'post', '/api/v1/auth/change-password', ['password_lama' => 'salah', 'password_baru' => 'Baru12345'])->assertStatus(429);
    }
}
