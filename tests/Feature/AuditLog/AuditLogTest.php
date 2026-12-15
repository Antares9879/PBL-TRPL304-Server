<?php

namespace Tests\Feature\AuditLog;

use App\Models\AuditLog;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use LogicException;
use Tests\TestCase;

class AuditLogTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->admin()->create();
    }

    public function test_otorisasi_hanya_admin_dan_read_only(): void
    {
        $peternak = User::factory()->peternak()->create();

        $this->getJson('/api/v1/audit-log')->assertStatus(401);
        $this->actingAs($peternak)->getJson('/api/v1/audit-log')->assertStatus(403);
        $this->actingAs($this->admin)->getJson('/api/v1/audit-log')->assertStatus(200);

        // Endpoint hanya GET (read-only)
        $this->actingAs($this->admin)->postJson('/api/v1/audit-log', [])->assertStatus(405);
        $this->actingAs($this->admin)->putJson('/api/v1/audit-log', [])->assertStatus(405);
        $this->actingAs($this->admin)->deleteJson('/api/v1/audit-log')->assertStatus(405);
        $this->actingAs($this->admin)->putJson('/api/v1/audit-log/1', [])->assertStatus(404);
        $this->actingAs($this->admin)->deleteJson('/api/v1/audit-log/1')->assertStatus(404);
    }

    public function test_default_rentang_7_hari_terakhir_wib_dan_meta_tanggal(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-07 10:00:00', 'Asia/Jakarta'));

        try {
            $hariIni = $this->sisipLog(['action' => 'login', 'timestamp' => '2026-12-07 08:00:00']); // 08:00 WIB -> 01:00 UTC
            $batasBawah = $this->sisipLog(['action' => 'create', 'timestamp' => '2026-12-01 00:00:00']); // awal hari ke-7 WIB
            $luarRentang = $this->sisipLog(['action' => 'old_action', 'timestamp' => '2026-11-30 23:59:59']); // hari ke-8 WIB

            $response = $this->actingAs($this->admin)->getJson('/api/v1/audit-log');

            $response->assertStatus(200)
                ->assertJsonPath('success', true)
                ->assertJsonPath('meta.tanggal_dari', '2026-12-01')
                ->assertJsonPath('meta.tanggal_sampai', '2026-12-07');

            $ids = array_column($response->json('data'), 'id');
            $this->assertContains($hariIni, $ids);
            $this->assertContains($batasBawah, $ids);
            $this->assertNotContains($luarRentang, $ids);
        } finally {
            CarbonImmutable::setTestNow();
        }
    }

    public function test_filter_rentang_tanggal_inklusif_wib_dan_aturan_parsial(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-07 12:00:00', 'Asia/Jakarta'));

        try {
            // 2026-12-01 23:30:00 WIB = 2026-12-01 16:30:00 UTC
            $malamWib = $this->sisipLog(['action' => 'malam', 'timestamp' => '2026-12-01 23:30:00']);
            // 2026-12-02 00:15:00 WIB = 2026-12-01 17:15:00 UTC (harus masuk ke tanggal 2026-12-02 WIB, bukan 2026-12-01)
            $diniHariWib = $this->sisipLog(['action' => 'dini_hari', 'timestamp' => '2026-12-02 00:15:00']);

            $resp1 = $this->actingAs($this->admin)
                ->getJson('/api/v1/audit-log?tanggal_dari=2026-12-01&tanggal_sampai=2026-12-01')
                ->assertStatus(200);

            $ids1 = array_column($resp1->json('data'), 'id');
            $this->assertContains($malamWib, $ids1);
            $this->assertNotContains($diniHariWib, $ids1);

            // Hanya tanggal_dari -> tanggal_sampai default hari ini
            $this->actingAs($this->admin)
                ->getJson('/api/v1/audit-log?tanggal_dari=2026-11-20')
                ->assertStatus(200)
                ->assertJsonPath('meta.tanggal_dari', '2026-11-20')
                ->assertJsonPath('meta.tanggal_sampai', '2026-12-07');

            // Hanya tanggal_sampai -> tanggal_dari = tanggal_sampai - 6 hari
            $this->actingAs($this->admin)
                ->getJson('/api/v1/audit-log?tanggal_sampai=2026-11-20')
                ->assertStatus(200)
                ->assertJsonPath('meta.tanggal_dari', '2026-11-14')
                ->assertJsonPath('meta.tanggal_sampai', '2026-11-20');
        } finally {
            CarbonImmutable::setTestNow();
        }
    }

    public function test_validasi_rentang_tanggal_dan_parameter_mengembalikan_422(): void
    {
        // tanggal_dari > tanggal_sampai
        $this->actingAs($this->admin)
            ->getJson('/api/v1/audit-log?tanggal_dari=2026-12-07&tanggal_sampai=2026-12-01')
            ->assertStatus(422)
            ->assertJsonStructure(['errors' => ['tanggal_dari']]);

        // Rentang > 90 hari (2026-09-01 s.d. 2026-12-07 = 98 hari)
        $this->actingAs($this->admin)
            ->getJson('/api/v1/audit-log?tanggal_dari=2026-09-01&tanggal_sampai=2026-12-07')
            ->assertStatus(422)
            ->assertJsonStructure(['errors' => ['tanggal_dari']]);

        // Format tanggal salah
        $this->actingAs($this->admin)
            ->getJson('/api/v1/audit-log?tanggal_dari=01-12-2026')
            ->assertStatus(422)
            ->assertJsonStructure(['errors' => ['tanggal_dari']]);

        // result tidak valid & limit di luar batas
        $this->actingAs($this->admin)
            ->getJson('/api/v1/audit-log?result=unknown&limit=101')
            ->assertStatus(422)
            ->assertJsonStructure(['errors' => ['result', 'limit']]);
    }

    public function test_cursor_pagination_urut_id_desc_tanpa_duplikat(): void
    {
        $sekarang = CarbonImmutable::now('Asia/Jakarta')->format('Y-m-d H:i:s');
        $dibuat = [];
        for ($i = 0; $i < 5; $i++) {
            $dibuat[] = $this->sisipLog(['action' => 'create', 'timestamp' => $sekarang]);
        }

        $hal1 = $this->actingAs($this->admin)
            ->getJson('/api/v1/audit-log?limit=2')
            ->assertStatus(200)
            ->assertJsonPath('meta.has_more', true);

        $cursor1 = $hal1->json('meta.next_cursor');
        $this->assertNotNull($cursor1);

        $hal2 = $this->actingAs($this->admin)
            ->getJson('/api/v1/audit-log?limit=2&cursor='.urlencode((string) $cursor1))
            ->assertStatus(200)
            ->assertJsonPath('meta.has_more', true);

        $cursor2 = $hal2->json('meta.next_cursor');
        $hal3 = $this->actingAs($this->admin)
            ->getJson('/api/v1/audit-log?limit=2&cursor='.urlencode((string) $cursor2))
            ->assertStatus(200)
            ->assertJsonPath('meta.has_more', false);

        $semuaId = array_merge(
            array_column($hal1->json('data'), 'id'),
            array_column($hal2->json('data'), 'id'),
            array_column($hal3->json('data'), 'id'),
        );

        $this->assertSame(array_reverse($dibuat), $semuaId);
    }

    public function test_filter_kombinasi_dan_eager_load_actor_serta_sistem_null(): void
    {
        $peternak = User::factory()->peternak()->create(['nama' => 'Peternak Uji', 'email' => 'uji@smartbreeding.test']);
        $sekarang = CarbonImmutable::now('Asia/Jakarta')->format('Y-m-d H:i:s');

        $idCocok = $this->sisipLog([
            'actor_user_id' => $peternak->id,
            'event_type' => 'DATA_INSERT',
            'action' => 'create',
            'object_table' => 'domba',
            'object_id' => 99,
            'result' => 'success',
            'detail' => ['changed_fields' => ['tag_id']],
            'timestamp' => $sekarang,
        ]);

        $idSistem = $this->sisipLog([
            'actor_user_id' => null,
            'action' => 'bulk_import',
            'object_table' => 'domba',
            'result' => 'failed',
            'timestamp' => $sekarang,
        ]);

        // Filter spesifik
        $respFilter = $this->actingAs($this->admin)
            ->getJson("/api/v1/audit-log?action=create&object_table=domba&actor_user_id={$peternak->id}&result=success")
            ->assertStatus(200);

        $dataFilter = $respFilter->json('data');
        $this->assertCount(1, $dataFilter);
        $this->assertSame($idCocok, $dataFilter[0]['id']);
        $this->assertSame([
            'id' => $peternak->id,
            'nama' => 'Peternak Uji',
            'email' => 'uji@smartbreeding.test',
        ], $dataFilter[0]['actor']);

        // Cek aksi sistem memiliki actor === null
        $respSemua = $this->actingAs($this->admin)->getJson('/api/v1/audit-log?result=failed')->assertStatus(200);
        $itemSistem = collect($respSemua->json('data'))->firstWhere('id', $idSistem);
        $this->assertNotNull($itemSistem);
        $this->assertNull($itemSistem['actor_user_id']);
        $this->assertNull($itemSistem['actor']);
    }

    public function test_model_audit_log_bersifat_append_only(): void
    {
        $id = $this->sisipLog(['action' => 'login']);
        $log = AuditLog::findOrFail($id);

        $this->expectException(LogicException::class);
        $log->delete();
    }

    /**
     * Sisipkan baris ke `audit_log` dengan waktu dalam WIB yang dikonversi ke zona waktu aplikasi.
     *
     * @param  array<string, mixed>  $atribut
     */
    private function sisipLog(array $atribut): int
    {
        $wib = $atribut['timestamp'] ?? CarbonImmutable::now('Asia/Jakarta')->format('Y-m-d H:i:s');
        $waktuDb = CarbonImmutable::parse((string) $wib, 'Asia/Jakarta')
            ->setTimezone((string) config('app.timezone'))
            ->format('Y-m-d H:i:s');

        return (int) DB::table('audit_log')->insertGetId([
            'actor_user_id' => array_key_exists('actor_user_id', $atribut) ? $atribut['actor_user_id'] : $this->admin->id,
            'event_type' => $atribut['event_type'] ?? null,
            'action' => $atribut['action'] ?? 'login',
            'object_table' => $atribut['object_table'] ?? 'users',
            'object_id' => $atribut['object_id'] ?? null,
            'route' => $atribut['route'] ?? null,
            'method' => $atribut['method'] ?? null,
            'timestamp' => $waktuDb,
            'result' => $atribut['result'] ?? 'success',
            'status_code' => $atribut['status_code'] ?? 200,
            'request_id' => $atribut['request_id'] ?? null,
            'ip_address' => $atribut['ip_address'] ?? null,
            'detail' => isset($atribut['detail']) ? json_encode($atribut['detail']) : null,
        ]);
    }
}
