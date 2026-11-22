<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\User\Concerns\PakaiToken;
use Tests\TestCase;

/**
 * Masa berlaku token (fixed expiry per role) + prune terjadwal.
 * WAJIB dijalankan terhadap MySQL uji (mysql_test). BELUM PERNAH DIJALANKAN (ditulis tanpa Laravel/MySQL di sandbox).
 *
 * Catatan: travelTo(now()->addDays(n)) bersifat kumulatif terhadap waktu uji yang sedang berlaku.
 */
class TokenKedaluwarsaTest extends TestCase
{
    use PakaiToken, RefreshDatabase;

    /** @return array<string,mixed> isi `data` respons login */
    private function login(User $user): array
    {
        return $this->panggil(null, 'post', '/api/v1/auth/login', ['email' => $user->email, 'password' => 'password'])
            ->assertOk()
            ->json('data');
    }

    public static function masaPerRole(): array
    {
        return [
            'admin 7 hari' => ['admin', 7],
            'peternak 30 hari' => ['peternak', 30],
        ];
    }

    #[DataProvider('masaPerRole')]
    public function test_login_menerbitkan_token_dengan_expires_at_sesuai_role(string $role, int $hari): void
    {
        $user = User::factory()->$role()->create();

        $data = $this->login($user);

        $harapan = now()->addDays($hari)->timestamp;
        $this->assertArrayHasKey('expires_at', $data);
        $this->assertEqualsWithDelta($harapan, Carbon::parse($data['expires_at'])->timestamp, 5);

        $tersimpan = DB::table('personal_access_tokens')->where('tokenable_id', $user->id)->value('expires_at');
        $this->assertNotNull($tersimpan);
        $this->assertEqualsWithDelta($harapan, Carbon::parse($tersimpan)->timestamp, 5);
    }

    public function test_bentuk_respons_login_hanya_menambah_expires_at(): void
    {
        $user = User::factory()->peternak()->create();

        $data = $this->login($user);

        $this->assertSame(['token', 'expires_at', 'user'], array_keys($data));
        $this->assertSame(['id', 'nama', 'email', 'role', 'kandang_tugas'], array_keys($data['user']));
    }

    public function test_token_admin_diterima_sebelum_dan_ditolak_sesudah_7_hari(): void
    {
        $data = $this->login(User::factory()->admin()->create());
        $token = $data['token'];

        $this->panggil($token, 'get', '/api/v1/auth/me')->assertOk();

        $this->travelTo(now()->addDays(6));
        $this->panggil($token, 'get', '/api/v1/auth/me')->assertOk();

        $this->travelTo(now()->addDays(2)); // total 8 hari
        $this->panggil($token, 'get', '/api/v1/auth/me')
            ->assertStatus(401)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Tidak terautentikasi');
    }

    public function test_token_peternak_diterima_sebelum_dan_ditolak_sesudah_30_hari(): void
    {
        $data = $this->login(User::factory()->peternak()->create());
        $token = $data['token'];

        $this->travelTo(now()->addDays(29));
        $this->panggil($token, 'get', '/api/v1/auth/me')->assertOk();

        $this->travelTo(now()->addDays(2)); // total 31 hari
        $this->panggil($token, 'get', '/api/v1/auth/me')->assertStatus(401);
    }

    public function test_masa_tidak_diperpanjang_saat_token_dipakai(): void
    {
        // Fixed expiry: pemakaian harian tidak menggeser expires_at (sliding ditunda).
        $data = $this->login(User::factory()->admin()->create());
        $token = $data['token'];

        foreach ([1, 2, 3, 4, 5, 6] as $hariKe) {
            $this->travelTo(now()->addDay());
            $this->panggil($token, 'get', '/api/v1/auth/me')->assertOk();
        }

        $this->travelTo(now()->addDays(2)); // total 8 hari sejak login, walau dipakai tiap hari
        $this->panggil($token, 'get', '/api/v1/auth/me')->assertStatus(401);
    }

    public function test_token_lama_tanpa_expires_at_tetap_mati_lewat_pengaman_global(): void
    {
        $user = User::factory()->peternak()->create();
        $token = $this->tokenUntuk($user); // createToken tanpa expires_at (seperti token sebelum fitur ini)

        $this->assertNull(DB::table('personal_access_tokens')->where('tokenable_id', $user->id)->value('expires_at'));

        $this->travelTo(now()->addDays(29));
        $this->panggil($token, 'get', '/api/v1/auth/me')->assertOk();

        $this->travelTo(now()->addDays(2)); // total 31 hari > sanctum.expiration (43200 menit)
        $this->panggil($token, 'get', '/api/v1/auth/me')->assertStatus(401);
    }

    public function test_prune_menghapus_baris_kedaluwarsa_melewati_masa_tenggang_saja(): void
    {
        $user = User::factory()->create();
        $user->createToken('basi', ['*'], now()->subDays(3));          // lewat tenggang 24 jam → dihapus
        $user->createToken('masih-tenggang', ['*'], now()->subHours(2)); // kedaluwarsa tapi < 24 jam → tetap
        $user->createToken('aktif', ['*'], now()->addDay());             // aktif → tetap

        $this->artisan('sanctum:prune-expired', ['--hours' => 24])->assertExitCode(0);

        $sisa = DB::table('personal_access_tokens')->pluck('name')->sort()->values()->all();
        $this->assertSame(['aktif', 'masih-tenggang'], $sisa);
    }

    public function test_prune_juga_menghapus_token_lama_tanpa_expires_at_yang_melewati_batas_global(): void
    {
        $user = User::factory()->create();
        $user->createToken('lama');
        $user->createToken('baru');
        DB::table('personal_access_tokens')->where('name', 'lama')->update(['created_at' => now()->subDays(32)]);

        $this->artisan('sanctum:prune-expired', ['--hours' => 24])->assertExitCode(0);

        $this->assertSame(['baru'], DB::table('personal_access_tokens')->pluck('name')->all());
    }

    public function test_prune_terdaftar_di_scheduler(): void
    {
        $this->artisan('schedule:list')
            ->expectsOutputToContain('sanctum:prune-expired')
            ->assertExitCode(0);
    }
}
