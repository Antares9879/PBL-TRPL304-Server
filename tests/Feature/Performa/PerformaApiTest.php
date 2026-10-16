<?php

namespace Tests\Feature\Performa;

use App\Models\Domba;
use App\Models\PerformaDomba;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PerformaApiTest extends TestCase
{
    use RefreshDatabase;

    private function payload(Domba $domba, array $override = []): array
    {
        return array_merge([
            'client_uuid' => fake()->uuid(),
            'domba_id' => $domba->id,
            'tanggal_catat' => now()->subDays(5)->format('Y-m-d'),
            'berat' => 42.25,
        ], $override);
    }

    public function test_tanpa_token_ditolak_401(): void
    {
        $domba = Domba::factory()->create();

        $this->postJson('/api/v1/performa', $this->payload($domba))->assertUnauthorized();
        $this->getJson('/api/v1/performa?domba_id='.$domba->id)->assertUnauthorized();
    }

    public function test_peternak_mencatat_dan_pencatat_diambil_dari_token_bukan_payload(): void
    {
        $peternak = User::factory()->peternak()->create();
        $orangLain = User::factory()->create();
        $domba = Domba::factory()->create();
        Sanctum::actingAs($peternak);

        $this->postJson('/api/v1/performa', $this->payload($domba, ['dicatat_oleh' => $orangLain->id]))
            ->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.dicatat_oleh', $peternak->id);

        $this->assertSame($peternak->id, PerformaDomba::query()->first()->dicatat_oleh);
    }

    public function test_admin_juga_boleh_mencatat(): void
    {
        Sanctum::actingAs(User::factory()->admin()->create());

        $this->postJson('/api/v1/performa', $this->payload(Domba::factory()->create()))->assertCreated();
    }

    public function test_entri_hanya_catatan_kesehatan_diterima(): void
    {
        Sanctum::actingAs(User::factory()->create());
        $domba = Domba::factory()->create();

        $this->postJson('/api/v1/performa', [
            'client_uuid' => fake()->uuid(),
            'domba_id' => $domba->id,
            'tanggal_catat' => now()->subDay()->format('Y-m-d'),
            'catatan_kesehatan' => 'Pincang sementara',
        ])->assertCreated()->assertJsonPath('data.berat', null);
    }

    public function test_tanpa_berat_bcs_maupun_catatan_ditolak(): void
    {
        Sanctum::actingAs(User::factory()->create());
        $domba = Domba::factory()->create();

        $this->postJson('/api/v1/performa', [
            'client_uuid' => fake()->uuid(),
            'domba_id' => $domba->id,
            'tanggal_catat' => now()->subDay()->format('Y-m-d'),
        ])->assertStatus(422)->assertJsonValidationErrors('berat');
    }

    #[DataProvider('payloadTidakValid')]
    public function test_validasi_menolak_nilai_tidak_wajar(array $override, string $kolom): void
    {
        Sanctum::actingAs(User::factory()->create());
        $domba = Domba::factory()->create();

        $this->postJson('/api/v1/performa', $this->payload($domba, $override))
            ->assertStatus(422)
            ->assertJsonValidationErrors($kolom);
    }

    public static function payloadTidakValid(): array
    {
        return [
            'berat negatif' => [['berat' => -1], 'berat'],
            'berat terlalu besar' => [['berat' => 500], 'berat'],
            'berat 3 desimal' => [['berat' => 45.123], 'berat'],
            'bcs di atas skala' => [['bcs_score' => 5.5], 'bcs_score'],
            'bcs di bawah skala' => [['bcs_score' => 0.5], 'bcs_score'],
            'tanggal terlalu jauh depan' => [['tanggal_catat' => date('Y-m-d', strtotime('+3 days'))], 'tanggal_catat'], // now() tidak tersedia: data provider berjalan sebelum aplikasi di-boot
            'format tanggal salah' => [['tanggal_catat' => '15/10/2026'], 'tanggal_catat'],
            'uuid bukan uuid' => [['client_uuid' => 'bukan-uuid'], 'client_uuid'],
            'domba tidak ada' => [['domba_id' => 999999], 'domba_id'],
        ];
    }

    public function test_tanggal_hari_ini_dan_besok_diterima_toleransi_zona_waktu(): void
    {
        Sanctum::actingAs(User::factory()->create());
        $domba = Domba::factory()->create();

        $this->postJson('/api/v1/performa', $this->payload($domba, ['tanggal_catat' => now()->format('Y-m-d')]))->assertCreated();
        $this->postJson('/api/v1/performa', $this->payload($domba, ['tanggal_catat' => now()->addDay()->format('Y-m-d')]))->assertCreated();
    }

    public function test_tanggal_sebelum_tanggal_lahir_ditolak(): void
    {
        Sanctum::actingAs(User::factory()->create());
        $domba = Domba::factory()->create(['tanggal_lahir' => now()->subMonths(6)->format('Y-m-d')]);

        $this->postJson('/api/v1/performa', $this->payload($domba, ['tanggal_catat' => now()->subMonths(7)->format('Y-m-d')]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('tanggal_catat');
    }

    public function test_domba_pending_dan_non_aktif_ditolak_tetapi_breeding_stock_diterima(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->postJson('/api/v1/performa', $this->payload(Domba::factory()->pending()->create()))
            ->assertStatus(422)->assertJsonValidationErrors('domba_id');

        $this->postJson('/api/v1/performa', $this->payload(Domba::factory()->nonAktif()->create()))
            ->assertStatus(422)->assertJsonValidationErrors('domba_id');

        $this->postJson('/api/v1/performa', $this->payload(Domba::factory()->breedingStock()->create()))
            ->assertCreated();

        $this->assertSame(1, PerformaDomba::query()->count());
    }

    public function test_riwayat_terbaru_dulu_dengan_cursor_pagination(): void
    {
        Sanctum::actingAs(User::factory()->create());
        $domba = Domba::factory()->create();

        foreach (range(1, 25) as $i) {
            PerformaDomba::factory()->for($domba)->create([
                'tanggal_catat' => now()->subDays($i)->format('Y-m-d'),
            ]);
        }
        PerformaDomba::factory()->create(); // milik domba lain: tidak boleh ikut

        $halaman1 = $this->getJson("/api/v1/performa?domba_id={$domba->id}&limit=10")
            ->assertOk()
            ->assertJsonCount(10, 'data')
            ->assertJsonPath('meta.has_more', true);

        $tanggal = array_column($halaman1->json('data'), 'tanggal_catat');
        $urut = $tanggal;
        rsort($urut);
        $this->assertSame($urut, $tanggal, 'harus terurut dari tanggal terbaru');

        $halaman2 = $this->getJson("/api/v1/performa?domba_id={$domba->id}&limit=10&cursor=".$halaman1->json('meta.next_cursor'))
            ->assertOk()
            ->assertJsonCount(10, 'data');

        $this->assertEmpty(array_intersect(
            array_column($halaman1->json('data'), 'id'),
            array_column($halaman2->json('data'), 'id'),
        ), 'halaman tidak boleh tumpang tindih');
    }

    public function test_index_wajib_domba_id(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/v1/performa')->assertStatus(422)->assertJsonValidationErrors('domba_id');
    }

    public function test_tidak_ada_jalur_update_maupun_delete(): void
    {
        Sanctum::actingAs(User::factory()->admin()->create());
        $entri = PerformaDomba::factory()->create();

        foreach (['putJson', 'patchJson', 'deleteJson'] as $metode) {
            $status = $this->$metode("/api/v1/performa/{$entri->id}", ['berat' => 1])->getStatusCode();
            $this->assertContains($status, [404, 405], "$metode harus tidak tersedia");
        }

        $this->assertDatabaseHas('performa_domba', ['id' => $entri->id]);
    }
}
