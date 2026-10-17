<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Item ranking Mode 2 (lima field inti) atau Mode 3 (ditambah rincian performa & indeks). Urutan key = urutan kontrak. */
class KekerabatanRecommendationResource extends JsonResource
{
    private const KUNCI = [
        'domba_id', 'tag_id', 'nilai_f', 'label_risiko', 'tingkat_kepercayaan_data',
        'skor_performa', 'skor_basis', 'skor_kandidat',
        'status_data_performa', 'status_data_basis', 'status_data_kandidat',
        'agregasi_tidak_langsung', 'indeks_gabungan',
    ];

    public function toArray(Request $request): array
    {
        $hasil = [];
        foreach (self::KUNCI as $k) {
            if (array_key_exists($k, $this->resource)) {
                $hasil[$k] = $this->resource[$k];
            }
        }

        return $hasil;
    }
}
