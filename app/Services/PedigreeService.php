<?php

namespace App\Services;

use App\Enums\ArahPedigree;
use App\Queries\PedigreeQuery;
use App\Support\PedigreeTreeBuilder;

/** Tiga query tetap per request (akar via route binding + relasi + atribut), berapa pun ukuran pohon. */
final class PedigreeService
{
    public const BATAS_SIMPUL_DEFAULT = 500;

    public function __construct(
        private readonly PedigreeQuery $query,
        private readonly PedigreeTreeBuilder $builder,
        private readonly int $batasSimpul = self::BATAS_SIMPUL_DEFAULT,
    ) {}

    /**
     * @return array{pohon: array<string,mixed>, meta: array<string,mixed>}
     */
    public function susun(int $dombaId, ArahPedigree $arah, int $kedalaman): array
    {
        $baris = $this->query->relasi($dombaId, $arah, $kedalaman);
        $hasil = $this->builder->kerangka($baris, $dombaId, $arah, $kedalaman, $this->batasSimpul);
        $atribut = $this->query->atribut($hasil['ids']);

        return [
            'pohon' => $this->builder->lengkapi($hasil['kerangka'], $atribut),
            'meta' => [
                'arah' => $arah->value,
                'kedalaman' => $kedalaman,
                'jumlah_simpul' => $hasil['jumlah'],
                'batas_simpul' => $this->batasSimpul,
                'terpotong' => $hasil['terpotong'],
            ],
        ];
    }
}
