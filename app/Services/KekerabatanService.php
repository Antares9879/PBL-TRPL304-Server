<?php

namespace App\Services;

use App\Models\Domba;

class KekerabatanService
{
    protected array $memo = [];

    protected array $silsilahCache = [];

    /**
     * Menghitung koefisien inbreeding F untuk 1 pasang (sire & dam)
     * F_anak = 1/2 * a(sire, dam)
     */
    public function hitungInbreeding(?string $sireId, ?string $damId): float
    {
        if (! $sireId || ! $damId) {
            return 0.0;
        }

        $this->loadSilsilah($sireId, $damId);

        $a = $this->hitungA($sireId, $damId);

        return 0.5 * $a;
    }

    /**
     * a(X, Y) = 1/2 * ( a(sire(X), Y) + a(dam(X), Y) )
     * Jika X == Y, a(X, X) = 1 + F(X)
     */
    protected function hitungA(?string $x, ?string $y): float
    {
        if (! $x || ! $y) {
            return 0.0;
        }

        // Pastikan order konsisten untuk memoization (a(X,Y) == a(Y,X))
        $key = $x < $y ? "{$x}_{$y}" : "{$y}_{$x}";

        if (isset($this->memo[$key])) {
            return $this->memo[$key];
        }

        if ($x === $y) {
            // a(X, X) = 1 + F(X) = 1 + 1/2 * a(sire(X), dam(X))
            $sireX = $this->silsilahCache[$x]['sire_id'] ?? null;
            $damX = $this->silsilahCache[$x]['dam_id'] ?? null;
            $fx = ($sireX && $damX) ? 0.5 * $this->hitungA($sireX, $damX) : 0.0;
            $result = 1.0 + $fx;
        } else {
            // Traverse up from the younger / deeper one to optimize (simple heuristic: just pick x)
            $sireX = $this->silsilahCache[$x]['sire_id'] ?? null;
            $damX = $this->silsilahCache[$x]['dam_id'] ?? null;

            $result = 0.5 * ($this->hitungA($sireX, $y) + $this->hitungA($damX, $y));
        }

        $this->memo[$key] = $result;

        return $result;
    }

    /**
     * Memuat semua ancestor ke memory (silsilahCache) untuk menghindari N+1 query.
     */
    protected function loadSilsilah(string $sireId, string $damId): void
    {
        // Untuk kemudahan dan performa di set data ~2000,
        // muat semua domba yang punya sire atau dam ke memory, atau muat semua id, sire_id, dam_id
        if (empty($this->silsilahCache)) {
            $dombas = Domba::select('id', 'sire_id', 'dam_id', 'is_foundation_stock')->get();
            foreach ($dombas as $domba) {
                $this->silsilahCache[$domba->id] = [
                    'sire_id' => $domba->sire_id,
                    'dam_id' => $domba->dam_id,
                    'is_foundation_stock' => (bool) $domba->is_foundation_stock,
                ];
            }
        }
    }
}
