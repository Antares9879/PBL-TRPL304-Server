<?php

namespace Tests\Feature\Kekerabatan;

use App\Models\Domba;
use App\Queries\KekerabatanCacheQuery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\TestCase;

class KekerabatanCacheQueryTest extends TestCase
{
    use RefreshDatabase;

    public function test_jantan_basis_returns_betina_id_from_cache(): void
    {
        $jantan = Domba::factory()->jantan()->create();
        $betina = Domba::factory()->betina()->create();
        $this->insertCacheRow($jantan, $betina);

        $hasil = app(KekerabatanCacheQuery::class)->untukBasis($jantan->id, 'jantan');

        $this->assertSame([$betina->id], array_column($hasil, 'lawan_id'));
    }

    public function test_betina_basis_returns_jantan_id_from_cache(): void
    {
        $jantan = Domba::factory()->jantan()->create();
        $betina = Domba::factory()->betina()->create();
        $this->insertCacheRow($jantan, $betina);

        $hasil = app(KekerabatanCacheQuery::class)->untukBasis($betina->id, 'betina');

        $this->assertSame([$jantan->id], array_column($hasil, 'lawan_id'));
    }

    public function test_rejects_gender_outside_allow_list(): void
    {
        $this->expectException(InvalidArgumentException::class);

        app(KekerabatanCacheQuery::class)->untukBasis(1, 'invalid');
    }

    private function insertCacheRow(Domba $jantan, Domba $betina): void
    {
        DB::table('kekerabatan_cache')->insert([
            'pasangan_id_1' => $jantan->id,
            'pasangan_id_2' => $betina->id,
            'nilai_f' => 0.125,
            'label_risiko' => 'berisiko',
            'tingkat_kepercayaan_data' => 'tinggi',
            'terakhir_dihitung' => now(),
        ]);
    }
}
