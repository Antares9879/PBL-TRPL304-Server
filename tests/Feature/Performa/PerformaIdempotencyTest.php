<?php

namespace Tests\Feature\Performa;

use App\Models\Domba;
use App\Models\PerformaDomba;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Sinkronisasi offline mengirim ulang entri yang sama saat koneksi putus di tengah jalan.
 * Catatan: constraint unique & balapan sebaiknya juga dijalankan di MySQL uji (bukan hanya SQLite).
 */
class PerformaIdempotencyTest extends TestCase
{
    use RefreshDatabase;

    private User $peternak;

    private Domba $domba;

    protected function setUp(): void
    {
        parent::setUp();

        $this->peternak = User::factory()->peternak()->create();
        $this->domba = Domba::factory()->create();
        Sanctum::actingAs($this->peternak);
    }

    private function payload(array $override = []): array
    {
        return array_merge([
            'client_uuid' => '3f2b8c1e-6a4d-4e0b-9c52-1d7a5b9e0f34',
            'domba_id' => $this->domba->id,
            'tanggal_catat' => now()->subDays(10)->format('Y-m-d'),
            'berat' => 45.5,
        ], $override);
    }

    public function test_client_uuid_yang_sama_tidak_menggandakan_entri(): void
    {
        $pertama = $this->postJson('/api/v1/performa', $this->payload());
        $kedua = $this->postJson('/api/v1/performa', $this->payload());

        $pertama->assertCreated();
        $kedua->assertOk();
        $this->assertSame($pertama->json('data.id'), $kedua->json('data.id'));
        $this->assertSame(1, PerformaDomba::query()->count());
    }

    public function test_client_uuid_sama_dengan_isi_berbeda_ditolak_dan_data_lama_utuh(): void
    {
        $this->postJson('/api/v1/performa', $this->payload())->assertCreated();

        $this->postJson('/api/v1/performa', $this->payload(['berat' => 60]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('client_uuid');

        $this->assertSame(1, PerformaDomba::query()->count());
        $this->assertEquals(45.5, PerformaDomba::query()->first()->berat);
    }

    public function test_retry_tetap_diterima_meski_domba_dinonaktifkan_setelah_entri_pertama(): void
    {
        $this->postJson('/api/v1/performa', $this->payload())->assertCreated();

        $this->domba->forceFill(['status' => 'non_aktif'])->save();

        $this->postJson('/api/v1/performa', $this->payload())->assertOk();
        $this->assertSame(1, PerformaDomba::query()->count());
    }

    public function test_uuid_huruf_besar_dan_kecil_dianggap_sama(): void
    {
        $uuid = '3F2B8C1E-6A4D-4E0B-9C52-1D7A5B9E0F34';

        $this->postJson('/api/v1/performa', $this->payload(['client_uuid' => $uuid]))->assertCreated();
        $this->postJson('/api/v1/performa', $this->payload(['client_uuid' => strtolower($uuid)]))->assertOk();

        $this->assertSame(1, PerformaDomba::query()->count());
    }

    public function test_dua_uuid_berbeda_dengan_isi_sama_adalah_dua_entri(): void
    {
        $this->postJson('/api/v1/performa', $this->payload())->assertCreated();
        $this->postJson('/api/v1/performa', $this->payload(['client_uuid' => '9a1d4c70-2b8e-4f63-8d15-7e0c3a6b2f91']))->assertCreated();

        $this->assertSame(2, PerformaDomba::query()->count());
    }

    /**
     * Mensimulasikan balapan: baris dengan UUID yang sama disisipkan oleh "request lain" tepat sebelum
     * insert kita. Insert kita kalah di unique index dan harus diperlakukan sebagai replay (bukan 500).
     */
    public function test_kalah_balapan_unique_dianggap_replay(): void
    {
        $payload = $this->payload();
        $sudahDisisipkan = false;

        PerformaDomba::creating(function () use ($payload, &$sudahDisisipkan) {
            if ($sudahDisisipkan) {
                return;
            }
            $sudahDisisipkan = true;

            DB::table('performa_domba')->insert([
                'client_uuid' => $payload['client_uuid'],
                'domba_id' => $payload['domba_id'],
                'tanggal_catat' => $payload['tanggal_catat'],
                'berat' => $payload['berat'],
                'dicatat_oleh' => $this->peternak->id,
                'created_at' => now(),
            ]);
        });

        try {
            $respons = $this->postJson('/api/v1/performa', $payload);
        } finally {
            // Hanya listener 'creating' yang dilepas; event updating/deleting milik trait AppendOnly tetap ada.
            Event::forget('eloquent.creating: '.PerformaDomba::class);
        }

        $respons->assertOk();
        $this->assertSame(1, PerformaDomba::query()->count());
    }
}
