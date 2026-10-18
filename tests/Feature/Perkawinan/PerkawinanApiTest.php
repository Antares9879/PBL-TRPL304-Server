<?php

namespace Tests\Feature\Perkawinan;

use App\Models\Domba;
use App\Models\RiwayatPerkawinan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * POST /perkawinan & GET /perkawinan.
 * WAJIB dijalankan terhadap MySQL uji (mysql_test). BELUM PERNAH DIJALANKAN (ditulis tanpa Laravel/MySQL di sandbox).
 */
class PerkawinanApiTest extends TestCase
{
    use RefreshDatabase;

    private function masuk(bool $admin = false): User
    {
        $user = $admin ? User::factory()->admin()->create() : User::factory()->peternak()->create();
        Sanctum::actingAs($user);

        return $user;
    }

    private function payload(Domba $sire, Domba $dam, array $override = []): array
    {
        return array_merge([
            'sire_id' => $sire->id,
            'dam_id' => $dam->id,
            'tanggal_kawin' => now()->subMonths(3)->format('Y-m-d'),
            'blok_kandang' => 'Blok 2',
        ], $override);
    }

    // ------------------------------------------------------------ otentikasi

    public function test_tanpa_token_401(): void
    {
        $this->getJson('/api/v1/perkawinan')->assertUnauthorized();
        $this->postJson('/api/v1/perkawinan', [])->assertUnauthorized();
        $this->postJson('/api/v1/perkawinan/1/laporkan-kelahiran', [])->assertUnauthorized();
    }

    // ------------------------------------------------------------ POST /perkawinan

    public function test_peternak_dan_admin_boleh_mendeklarasikan_perkawinan(): void
    {
        $sire = Domba::factory()->jantan()->create();
        $dam = Domba::factory()->betina()->create();

        $this->masuk(admin: false);
        $this->postJson('/api/v1/perkawinan', $this->payload($sire, $dam, ['tanggal_kawin' => now()->subMonths(3)->format('Y-m-d')]))->assertCreated();

        $this->masuk(admin: true);
        $this->postJson('/api/v1/perkawinan', $this->payload($sire, $dam, ['tanggal_kawin' => now()->subMonths(2)->format('Y-m-d')]))->assertCreated();
    }

    public function test_deklarasi_tersimpan_tanpa_pelapor_dan_tanpa_data_kelahiran_dan_diaudit(): void
    {
        $user = $this->masuk();
        $sire = Domba::factory()->jantan()->create();
        $dam = Domba::factory()->betina()->create();

        $res = $this->postJson('/api/v1/perkawinan', $this->payload($sire, $dam))
            ->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.sire_id', $sire->id)
            ->assertJsonPath('data.dam_id', $dam->id)
            ->assertJsonPath('data.blok_kandang', 'Blok 2')
            ->assertJsonPath('data.tanggal_kelahiran', null)
            ->assertJsonPath('data.kondisi_induk', null)
            ->assertJsonPath('data.dilaporkan_oleh', null);

        $this->assertDatabaseHas('riwayat_perkawinan', ['id' => $res->json('data.id'), 'dilaporkan_oleh' => null, 'tanggal_kelahiran' => null]);
        $this->assertDatabaseHas('audit_log', [
            'action' => 'create', 'object_table' => 'riwayat_perkawinan', 'object_id' => $res->json('data.id'),
            'actor_user_id' => $user->id, 'result' => 'success',
        ]);
    }

    public function test_field_data_kelahiran_di_payload_deklarasi_diabaikan(): void
    {
        $this->masuk();
        $sire = Domba::factory()->jantan()->create();
        $dam = Domba::factory()->betina()->create();

        $res = $this->postJson('/api/v1/perkawinan', $this->payload($sire, $dam, [
            'tanggal_kelahiran' => now()->format('Y-m-d'),
            'kondisi_induk' => 'baik',
            'dilaporkan_oleh' => User::factory()->create()->id,
        ]))->assertCreated();

        $this->assertDatabaseHas('riwayat_perkawinan', [
            'id' => $res->json('data.id'), 'tanggal_kelahiran' => null, 'kondisi_induk' => null, 'dilaporkan_oleh' => null,
        ]);
    }

    public function test_perkawinan_berulang_pada_tanggal_berbeda_sah_tetapi_identik_ditolak_409(): void
    {
        $this->masuk();
        $sire = Domba::factory()->jantan()->create();
        $dam = Domba::factory()->betina()->create();
        $tanggal = now()->subMonths(4)->format('Y-m-d');

        $this->postJson('/api/v1/perkawinan', $this->payload($sire, $dam, ['tanggal_kawin' => $tanggal]))->assertCreated();
        $this->postJson('/api/v1/perkawinan', $this->payload($sire, $dam, ['tanggal_kawin' => now()->subMonths(1)->format('Y-m-d')]))->assertCreated();

        $this->postJson('/api/v1/perkawinan', $this->payload($sire, $dam, ['tanggal_kawin' => $tanggal]))
            ->assertStatus(409)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Perkawinan yang sama sudah tercatat');

        $this->assertSame(2, RiwayatPerkawinan::query()->count());
    }

    public function test_sire_betina_dam_jantan_pending_dan_non_aktif_ditolak_422(): void
    {
        $this->masuk();
        $jantan = Domba::factory()->jantan()->create();
        $betina = Domba::factory()->betina()->create();

        $this->postJson('/api/v1/perkawinan', $this->payload($betina, $betina))
            ->assertStatus(422)->assertJsonValidationErrors('sire_id');
        $this->postJson('/api/v1/perkawinan', $this->payload($jantan, $jantan))
            ->assertStatus(422)->assertJsonValidationErrors('dam_id');

        $this->postJson('/api/v1/perkawinan', $this->payload(Domba::factory()->jantan()->pending()->create(), $betina))
            ->assertStatus(422)->assertJsonValidationErrors('sire_id');
        $this->postJson('/api/v1/perkawinan', $this->payload($jantan, Domba::factory()->betina()->nonAktif()->create()))
            ->assertStatus(422)->assertJsonValidationErrors('dam_id');

        $this->assertSame(0, RiwayatPerkawinan::query()->count());
    }

    public function test_tanggal_kawin_sebelum_tanggal_lahir_tetua_ditolak(): void
    {
        $this->masuk();
        $sire = Domba::factory()->jantan()->create(['tanggal_lahir' => now()->subMonths(2)->format('Y-m-d')]);
        $dam = Domba::factory()->betina()->create();

        $this->postJson('/api/v1/perkawinan', $this->payload($sire, $dam, ['tanggal_kawin' => now()->subMonths(5)->format('Y-m-d')]))
            ->assertStatus(422)->assertJsonValidationErrors('sire_id');
    }

    public static function payloadTidakValid(): array
    {
        return [
            'tanggal format salah' => [['tanggal_kawin' => '15/10/2026'], 'tanggal_kawin'],
            'tanggal jauh di depan' => [['tanggal_kawin' => date('Y-m-d', strtotime('+3 days'))], 'tanggal_kawin'], // now() belum tersedia di data provider
            'tanggal kosong' => [['tanggal_kawin' => null], 'tanggal_kawin'],
            'sire tidak ada' => [['sire_id' => 999999], 'sire_id'],
            'dam tidak ada' => [['dam_id' => 999999], 'dam_id'],
            'sire bukan angka' => [['sire_id' => '1abc'], 'sire_id'],
            'blok terlalu panjang' => [['blok_kandang' => str_repeat('x', 101)], 'blok_kandang'],
        ];
    }

    #[DataProvider('payloadTidakValid')]
    public function test_validasi_deklarasi(array $override, string $kolom): void
    {
        $this->masuk();
        $sire = Domba::factory()->jantan()->create();
        $dam = Domba::factory()->betina()->create();

        $this->postJson('/api/v1/perkawinan', $this->payload($sire, $dam, $override))
            ->assertStatus(422)->assertJsonValidationErrors($kolom);
    }

    // ------------------------------------------------------------ GET /perkawinan

    public function test_index_urut_id_naik_dengan_cursor_tanpa_duplikat(): void
    {
        $this->masuk();
        $sire = Domba::factory()->jantan()->create();
        $dam = Domba::factory()->betina()->create();
        RiwayatPerkawinan::factory()->count(25)->for($sire, 'sire')->for($dam, 'dam')->create();

        $p1 = $this->getJson('/api/v1/perkawinan?limit=10')
            ->assertOk()
            ->assertJsonCount(10, 'data')
            ->assertJsonPath('meta.has_more', true);
        $p2 = $this->getJson('/api/v1/perkawinan?limit=10&cursor='.$p1->json('meta.next_cursor'))->assertOk()->assertJsonCount(10, 'data');
        $p3 = $this->getJson('/api/v1/perkawinan?limit=10&cursor='.$p2->json('meta.next_cursor'))->assertOk()->assertJsonCount(5, 'data');

        $id = array_merge(array_column($p1->json('data'), 'id'), array_column($p2->json('data'), 'id'), array_column($p3->json('data'), 'id'));
        $urut = $id;
        sort($urut);
        $this->assertSame($urut, $id);
        $this->assertCount(25, array_unique($id));
        $this->assertFalse($p3->json('meta.has_more'));
    }

    public function test_index_filter_sire_dam_dan_sudah_melahirkan(): void
    {
        $this->masuk();
        $sire1 = Domba::factory()->jantan()->create();
        $sire2 = Domba::factory()->jantan()->create();
        $dam1 = Domba::factory()->betina()->create();
        $dam2 = Domba::factory()->betina()->create();
        $a = RiwayatPerkawinan::factory()->for($sire1, 'sire')->for($dam1, 'dam')->create();
        $b = RiwayatPerkawinan::factory()->for($sire1, 'sire')->for($dam2, 'dam')->create();
        $c = RiwayatPerkawinan::factory()->for($sire2, 'sire')->for($dam1, 'dam')->sudahMelahirkan()->create();

        $ids = fn (string $query): array => array_column($this->getJson("/api/v1/perkawinan{$query}")->assertOk()->json('data'), 'id');

        $this->assertSame([$a->id, $b->id], $ids("?sire_id={$sire1->id}"));
        $this->assertSame([$a->id, $c->id], $ids("?dam_id={$dam1->id}"));
        $this->assertSame([$c->id], $ids('?sudah_melahirkan=true'));
        $this->assertSame([$c->id], $ids('?sudah_melahirkan=1'));
        $this->assertSame([$a->id, $b->id], $ids('?sudah_melahirkan=false'));
        $this->assertSame([$a->id, $b->id], $ids('?sudah_melahirkan=0'));
        $this->assertSame([$a->id], $ids("?sire_id={$sire1->id}&dam_id={$dam1->id}"));
    }

    public function test_index_parameter_tidak_valid_422(): void
    {
        $this->masuk();

        $this->getJson('/api/v1/perkawinan?limit=101')->assertStatus(422)->assertJsonValidationErrors('limit');
        $this->getJson('/api/v1/perkawinan?limit=0')->assertStatus(422)->assertJsonValidationErrors('limit');
        $this->getJson('/api/v1/perkawinan?sudah_melahirkan=mungkin')->assertStatus(422)->assertJsonValidationErrors('sudah_melahirkan');
        $this->getJson('/api/v1/perkawinan?sire_id=1abc')->assertStatus(422)->assertJsonValidationErrors('sire_id');
    }

    public function test_tidak_ada_jalur_update_maupun_delete(): void
    {
        $this->masuk(admin: true);
        $riwayat = RiwayatPerkawinan::factory()->create();

        foreach (['putJson', 'patchJson', 'deleteJson'] as $metode) {
            $status = $this->$metode("/api/v1/perkawinan/{$riwayat->id}", ['blok_kandang' => 'X'])->getStatusCode();
            $this->assertContains($status, [404, 405], "$metode harus tidak tersedia");
        }
        $this->assertDatabaseHas('riwayat_perkawinan', ['id' => $riwayat->id]);
    }
}
