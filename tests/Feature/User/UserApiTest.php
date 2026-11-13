<?php

namespace Tests\Feature\User;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\User\Concerns\PakaiToken;
use Tests\TestCase;

/**
 * GET/POST/PUT /users. WAJIB dijalankan terhadap MySQL uji (mysql_test). BELUM PERNAH DIJALANKAN
 * (ditulis tanpa Laravel/MySQL di sandbox).
 */
class UserApiTest extends TestCase
{
    use PakaiToken, RefreshDatabase;

    private User $admin;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->admin()->create();
        $this->token = $this->tokenUntuk($this->admin);
    }

    private function payload(array $override = []): array
    {
        return array_merge([
            'nama' => 'Budi Santoso',
            'email' => 'budi@smartbreeding.test',
            'role' => 'peternak',
            'kandang_tugas' => 'Kandang A, Kandang B',
            'password' => 'Rahasia123',
        ], $override);
    }

    // ------------------------------------------------------------ otorisasi

    public function test_tanpa_token_401_dan_peternak_403_di_semua_endpoint(): void
    {
        $target = User::factory()->create();
        $peternak = $this->tokenUntuk(User::factory()->peternak()->create());
        $endpoint = [
            ['getJson', '/api/v1/users'],
            ['postJson', '/api/v1/users'],
            ['putJson', "/api/v1/users/{$target->id}"],
            ['postJson', "/api/v1/users/{$target->id}/reset-password"],
        ];

        foreach ($endpoint as [$metode, $uri]) {
            $this->panggil(null, str_replace('Json', '', $metode), $uri)->assertStatus(401);
            $this->panggil($peternak, str_replace('Json', '', $metode), $uri, ['password' => 'Rahasia123'])->assertStatus(403);
        }
    }

    // ------------------------------------------------------------ GET /users

    public function test_daftar_urut_id_dengan_cursor_tanpa_duplikat_dan_tanpa_password(): void
    {
        User::factory()->count(24)->create(); // + 1 admin = 25

        $p1 = $this->panggil($this->token, 'get', '/api/v1/users?limit=10')
            ->assertOk()->assertJsonCount(10, 'data')->assertJsonPath('meta.has_more', true);
        $p2 = $this->panggil($this->token, 'get', '/api/v1/users?limit=10&cursor='.$p1->json('meta.next_cursor'))->assertOk()->assertJsonCount(10, 'data');
        $p3 = $this->panggil($this->token, 'get', '/api/v1/users?limit=10&cursor='.$p2->json('meta.next_cursor'))->assertOk()->assertJsonCount(5, 'data');

        $id = array_merge(array_column($p1->json('data'), 'id'), array_column($p2->json('data'), 'id'), array_column($p3->json('data'), 'id'));
        $urut = $id;
        sort($urut);
        $this->assertSame($urut, $id);
        $this->assertCount(25, array_unique($id));
        $this->assertFalse($p3->json('meta.has_more'));

        $item = $p1->json('data.0');
        foreach (['id', 'nama', 'email', 'role', 'kandang_tugas', 'status', 'jumlah_entri', 'rincian_entri', 'created_at'] as $k) {
            $this->assertArrayHasKey($k, $item);
        }
        $this->assertArrayNotHasKey('password', $item);
    }

    public function test_filter_role_status_dan_search_dengan_wildcard_diescape(): void
    {
        User::factory()->peternak()->create(['nama' => 'Budi_1', 'email' => 'a1@x.test']);
        User::factory()->peternak()->create(['nama' => 'BudiX1', 'email' => 'a2@x.test']);
        User::factory()->peternak()->nonaktif()->create(['nama' => 'Siti', 'email' => 'siti@x.test']);

        $nama = fn (string $q): array => array_column($this->panggil($this->token, 'get', "/api/v1/users{$q}")->assertOk()->json('data'), 'nama');

        $this->assertSame(['Budi_1'], $nama('?search='.urlencode('i_1')));   // '_' literal, bukan satu karakter bebas
        $this->assertSame([], $nama('?search='.urlencode('%')));              // '%' literal
        $this->assertSame(['Siti'], $nama('?status=non_aktif'));
        $this->assertSame([$this->admin->nama], $nama('?role=admin'));
        $this->assertSame(['a1@x.test'], array_column($this->panggil($this->token, 'get', '/api/v1/users?search=a1@')->json('data'), 'email'));
    }

    public function test_parameter_daftar_tidak_valid_422(): void
    {
        foreach (['limit=0', 'limit=101', 'role=ngawur', 'status=ngawur'] as $q) {
            $this->panggil($this->token, 'get', "/api/v1/users?{$q}")->assertStatus(422);
        }
    }

    // ------------------------------------------------------------ POST /users

    public function test_buat_akun_role_dan_status_diatur_server_password_ter_hash_dan_tidak_bocor(): void
    {
        $res = $this->panggil($this->token, 'post', '/api/v1/users', $this->payload(['status' => 'non_aktif', 'email' => '  BUDI@SmartBreeding.TEST ']))
            ->assertCreated()
            ->assertJsonPath('data.email', 'budi@smartbreeding.test')   // dinormalisasi
            ->assertJsonPath('data.role', 'peternak')
            ->assertJsonPath('data.status', 'aktif')                     // payload status diabaikan
            ->assertJsonPath('data.jumlah_entri', 0);

        $this->assertStringNotContainsString('Rahasia123', $res->getContent());
        $this->assertArrayNotHasKey('password', $res->json('data'));

        $baris = DB::table('users')->where('id', $res->json('data.id'))->first();
        $this->assertNotSame('Rahasia123', $baris->password);
        $this->assertTrue(Hash::check('Rahasia123', $baris->password));
        $this->assertSame('peternak', $baris->role);
        $this->assertSame('aktif', $baris->status);

        $audit = AuditLog::query()->where(['action' => 'create', 'object_table' => 'users', 'object_id' => $baris->id])->firstOrFail();
        $this->assertSame($this->admin->id, $audit->actor_user_id);
        $this->assertStringNotContainsString('Rahasia123', json_encode($audit->detail));
        $this->assertStringNotContainsString($baris->password, json_encode($audit->detail));
    }

    public function test_email_ganda_422_tanpa_peduli_huruf_besar_kecil(): void
    {
        $this->panggil($this->token, 'post', '/api/v1/users', $this->payload())->assertCreated();

        $this->panggil($this->token, 'post', '/api/v1/users', $this->payload(['email' => 'BUDI@smartbreeding.test']))
            ->assertStatus(422)->assertJsonValidationErrors('email');
        $this->assertSame(1, User::query()->where('email', 'budi@smartbreeding.test')->count());
    }

    public static function payloadBuatTidakValid(): array
    {
        return [
            'nama kosong' => [['nama' => ''], 'nama'],
            'nama > 150' => [['nama' => str_repeat('x', 151)], 'nama'],
            'email salah format' => [['email' => 'bukan-email'], 'email'],
            'role di luar enum' => [['role' => 'superadmin'], 'role'],
            'kandang_tugas > 255' => [['kandang_tugas' => str_repeat('x', 256)], 'kandang_tugas'],
            'password < 8' => [['password' => 'Ab1'], 'password'],
            'password tanpa angka' => [['password' => 'HurufSaja'], 'password'],
            'password tanpa huruf' => [['password' => '12345678'], 'password'],
            'password > 72 byte' => [['password' => str_repeat('a1', 37)], 'password'],
            'password > 72 byte (multibyte)' => [['password' => str_repeat('é', 36).'a1'], 'password'],
        ];
    }

    #[DataProvider('payloadBuatTidakValid')]
    public function test_validasi_buat_akun(array $override, string $kolom): void
    {
        $jumlah = User::query()->count();

        $this->panggil($this->token, 'post', '/api/v1/users', $this->payload($override))
            ->assertStatus(422)->assertJsonValidationErrors($kolom);

        $this->assertSame($jumlah, User::query()->count());
    }

    // ------------------------------------------------------------ PUT /users/{user}

    public function test_edit_data_dan_audit_hanya_mencatat_nama_kolom(): void
    {
        $t = User::factory()->peternak()->create(['nama' => 'Lama', 'kandang_tugas' => 'Kandang A']);

        $this->panggil($this->token, 'put', "/api/v1/users/{$t->id}", ['nama' => 'Baru', 'kandang_tugas' => null])
            ->assertOk()->assertJsonPath('data.nama', 'Baru')->assertJsonPath('data.kandang_tugas', null);

        $audit = AuditLog::query()->where(['action' => 'update', 'object_table' => 'users', 'object_id' => $t->id, 'result' => 'success'])->firstOrFail();
        $this->assertEqualsCanonicalizing(['nama', 'kandang_tugas'], $audit->detail['kolom']);
    }

    public function test_ubah_role_diaudit_terpisah_dan_berlaku_seketika_tanpa_login_ulang(): void
    {
        $t = User::factory()->peternak()->create();
        $tokenT = $this->tokenUntuk($t);
        $this->panggil($tokenT, 'get', '/api/v1/users')->assertStatus(403);

        $this->panggil($this->token, 'put', "/api/v1/users/{$t->id}", ['role' => 'admin'])->assertOk()->assertJsonPath('data.role', 'admin');

        $this->panggil($tokenT, 'get', '/api/v1/users')->assertOk(); // role dibaca dari DB tiap request
        $audit = AuditLog::query()->where(['action' => 'ubah_role', 'object_id' => $t->id])->firstOrFail();
        $detail = $audit->detail;
        ksort($detail);
        $this->assertSame(['role_baru' => 'admin', 'role_lama' => 'peternak'], $detail);
    }

    public function test_email_baru_dinormalisasi_dan_duplikat_ditolak(): void
    {
        $a = User::factory()->create(['email' => 'a@x.test']);
        User::factory()->create(['email' => 'b@x.test']);

        $this->panggil($this->token, 'put', "/api/v1/users/{$a->id}", ['email' => 'B@X.TEST'])->assertStatus(422)->assertJsonValidationErrors('email');
        $this->panggil($this->token, 'put', "/api/v1/users/{$a->id}", ['email' => ' A@X.test '])->assertOk()->assertJsonPath('data.email', 'a@x.test'); // email sendiri: lolos
    }

    public function test_payload_kosong_field_tak_dikenal_dan_password_ditolak_422_tanpa_audit(): void
    {
        $t = User::factory()->create(['nama' => 'Tetap']);
        $hash = $t->password;

        $this->panggil($this->token, 'put', "/api/v1/users/{$t->id}", [])->assertStatus(422);
        $this->panggil($this->token, 'put', "/api/v1/users/{$t->id}", ['name' => 'X'])->assertStatus(422)->assertJsonValidationErrors('name');
        $this->panggil($this->token, 'put', "/api/v1/users/{$t->id}", ['nama' => 'X', 'password' => 'Baru12345'])->assertStatus(422)->assertJsonValidationErrors('password');

        $this->assertDatabaseHas('users', ['id' => $t->id, 'nama' => 'Tetap', 'password' => $hash]);
        $this->assertDatabaseMissing('audit_log', ['object_table' => 'users', 'object_id' => $t->id, 'action' => 'update']);
    }

    public function test_perubahan_yang_sama_dengan_nilai_sekarang_bukan_update(): void
    {
        $t = User::factory()->peternak()->create(['nama' => 'Sama']);

        $this->panggil($this->token, 'put', "/api/v1/users/{$t->id}", ['nama' => 'Sama', 'role' => 'peternak', 'status' => 'aktif'])->assertOk();

        $this->assertDatabaseMissing('audit_log', ['object_table' => 'users', 'object_id' => $t->id]);
    }

    public function test_id_bukan_angka_murni_atau_tidak_ada_404(): void
    {
        $this->panggil($this->token, 'put', '/api/v1/users/999999', ['nama' => 'X'])->assertNotFound()->assertJsonPath('success', false);
        $this->panggil($this->token, 'put', '/api/v1/users/1abc', ['nama' => 'X'])->assertNotFound();
        $this->panggil($this->token, 'post', '/api/v1/users/1abc/reset-password', ['password' => 'Baru12345'])->assertNotFound();
    }

    public function test_tidak_ada_jalur_delete(): void
    {
        $t = User::factory()->create();

        $status = $this->panggil($this->token, 'delete', "/api/v1/users/{$t->id}")->getStatusCode();

        $this->assertContains($status, [404, 405]);
        $this->assertDatabaseHas('users', ['id' => $t->id]);
    }
}
