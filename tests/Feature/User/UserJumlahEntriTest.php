<?php

namespace Tests\Feature\User;

use App\Models\Domba;
use App\Models\PerformaDomba;
use App\Models\RiwayatPerkawinan;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\User\Concerns\PakaiToken;
use Tests\TestCase;

/** jumlah_entri & rincian_entri. BELUM PERNAH DIJALANKAN (butuh MySQL uji). */
class UserJumlahEntriTest extends TestCase
{
    use PakaiToken, RefreshDatabase;

    public function test_rincian_menghitung_empat_sumber_dan_mengecualikan_yang_bukan(): void
    {
        $admin = User::factory()->admin()->create();
        $x = User::factory()->peternak()->create();
        $lain = User::factory()->peternak()->create();
        $domba = Domba::factory()->create();

        // performa: 2 manual (client_uuid terisi) dihitung; 1 entri server (client_uuid NULL, mis. bobot lahir) tidak; 1 milik orang lain tidak
        PerformaDomba::factory()->dariKlien()->count(2)->for($domba)->for($x, 'pencatat')->create();
        PerformaDomba::factory()->count(1)->for($domba)->for($x, 'pencatat')->create();
        PerformaDomba::factory()->dariKlien()->for($domba)->for($lain, 'pencatat')->create();

        // laporan kelahiran: 1 dilaporkan X (+ 1 belum melahirkan → dilaporkan_oleh NULL, tidak dihitung)
        RiwayatPerkawinan::factory()->sudahMelahirkan()->dilaporkanOleh($x)->create();
        RiwayatPerkawinan::factory()->create();

        // audit: create domba ×3 sukses, ×1 gagal (tidak dihitung); create riwayat ×2; aksi lain tidak dihitung
        foreach (range(1, 3) as $i) {
            AuditLogger::log('create', 'domba', $domba->id, 'success', [], $x->id);
        }
        AuditLogger::log('create', 'domba', $domba->id, 'failed', [], $x->id);
        foreach (range(1, 2) as $i) {
            AuditLogger::log('create', 'riwayat_perkawinan', 1, 'success', [], $x->id);
        }
        AuditLogger::log('update', 'domba', $domba->id, 'success', [], $x->id);
        AuditLogger::log('create', 'domba', $domba->id, 'success', [], $lain->id);

        $res = $this->panggil($this->tokenUntuk($admin), 'get', '/api/v1/users?search='.urlencode($x->email))->assertOk();

        $this->assertSame($x->id, $res->json('data.0.id'));
        $this->assertSame(['performa' => 2, 'domba_dibuat' => 3, 'perkawinan' => 2, 'kelahiran_dilaporkan' => 1], $res->json('data.0.rincian_entri'));
        $this->assertSame(8, $res->json('data.0.jumlah_entri'));
    }

    public function test_pengguna_tanpa_entri_bernilai_nol_bukan_null(): void
    {
        $admin = User::factory()->admin()->create();

        $res = $this->panggil($this->tokenUntuk($admin), 'get', '/api/v1/users')->assertOk();

        $this->assertSame(0, $res->json('data.0.jumlah_entri'));
        $this->assertSame(['performa' => 0, 'domba_dibuat' => 0, 'perkawinan' => 0, 'kelahiran_dilaporkan' => 0], $res->json('data.0.rincian_entri'));
    }

    public function test_jumlah_query_tidak_bergantung_jumlah_pengguna_pada_halaman(): void
    {
        $token = $this->tokenUntuk(User::factory()->admin()->create());
        $this->panggil($token, 'get', '/api/v1/users')->assertOk(); // pemanasan

        DB::enableQueryLog();
        $this->panggil($token, 'get', '/api/v1/users?limit=100')->assertOk();
        $sedikit = count(DB::getQueryLog());
        DB::flushQueryLog();

        User::factory()->count(30)->create();
        DB::flushQueryLog();
        $this->panggil($token, 'get', '/api/v1/users?limit=100')->assertOk();
        $banyak = count(DB::getQueryLog());

        $this->assertSame($sedikit, $banyak);
    }

    public function test_respons_me_tidak_menambah_query_agregat(): void
    {
        $token = $this->tokenUntuk(User::factory()->peternak()->create());
        $this->panggil($token, 'get', '/api/v1/auth/me')->assertOk(); // pemanasan

        DB::enableQueryLog();
        $res = $this->panggil($token, 'get', '/api/v1/auth/me')->assertOk();

        $this->assertArrayNotHasKey('jumlah_entri', $res->json('data'));
        $this->assertEmpty(array_filter(DB::getQueryLog(), fn (array $q): bool => str_contains($q['query'], 'audit_log') || str_contains($q['query'], 'performa_domba')));
    }
}
