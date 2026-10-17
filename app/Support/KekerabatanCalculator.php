<?php

namespace App\Support;

use App\Enums\LabelRisiko;
use App\Enums\TingkatKepercayaan;
use InvalidArgumentException;

/**
 * Tabular method untuk koefisien kekerabatan a(X,Y) dan inbreeding F — murni PHP (tanpa Laravel/DB).
 *
 *   a(X,X) = 1 + F(X)            F(X) = ½·a(sire(X), dam(X))  bila kedua tetua tercatat, selain itu 0
 *   a(X,Y) = ½·[a(sire(X),Y) + a(dam(X),Y)]   X = individu yang LEBIH AKHIR dalam urutan topologis
 *
 * nilaiF($jantan, $betina) = F anak hipotetik pasangan itu = ½·a(jantan, betina).
 *
 * Data buruk: urutan memakai Kahn (bukan id/tanggal lahir). Individu yang tidak bisa diurutkan
 * (siklus, atau keturunan dari siklus) dipotong tetuanya (dianggap tanpa tetua) dan kepercayaannya 0.
 * Tetua yang menunjuk id yang tidak ada dianggap NULL.
 */
final class KekerabatanCalculator
{
    /** @var array<int,int> id => indeks topologis (tetua selalu berindeks lebih kecil) */
    private array $urut = [];

    /** @var array<int,array{0:?int,1:?int}> id => [sire, dam] yang dipakai perhitungan */
    private array $tetua = [];

    /** @var array<int,bool> */
    private array $foundation = [];

    /** @var array<int,true> */
    private array $siklus = [];

    /** @var array<int,float> kunci = indeksX * N + indeksY (indeksX > indeksY) */
    private array $memoA = [];

    /** @var array<int,float> */
    private array $memoF = [];

    /** @var array<int,float> */
    private array $memoK = [];

    private int $n;

    /**
     * @param  list<array{id:int, sire_id:?int, dam_id:?int, is_foundation_stock:bool}>  $baris
     */
    public function __construct(
        array $baris,
        private readonly int $generasiKepercayaan = 3,
        private readonly float $tinggiMinimal = 0.9,
        private readonly float $sedangMinimal = 0.5,
    ) {
        $data = [];
        foreach ($baris as $b) {
            $data[(int) $b['id']] = [
                $b['sire_id'] === null ? null : (int) $b['sire_id'],
                $b['dam_id'] === null ? null : (int) $b['dam_id'],
                (bool) ($b['is_foundation_stock'] ?? false),
            ];
        }
        ksort($data);
        $this->n = max(count($data), 1);

        // Kahn: hanya tetua yang ada di data yang dihitung sebagai sisi.
        $sisa = [];
        $anak = [];
        foreach ($data as $id => [$s, $d]) {
            $induk = [];
            foreach ([$s, $d] as $p) {
                if ($p !== null && isset($data[$p])) {
                    $induk[$p] = true;
                }
            }
            $sisa[$id] = count($induk);
            foreach (array_keys($induk) as $p) {
                $anak[$p][] = $id;
            }
        }

        $antrian = [];
        foreach ($sisa as $id => $k) {
            if ($k === 0) {
                $antrian[] = $id;
            }
        }
        $indeks = 0;
        for ($i = 0; $i < count($antrian); $i++) {
            $id = $antrian[$i];
            $this->urut[$id] = $indeks++;
            [$s, $d, $f] = $data[$id];
            $this->tetua[$id] = [isset($data[$s ?? 0]) ? $s : null, isset($data[$d ?? 0]) ? $d : null];
            $this->foundation[$id] = $f;
            foreach ($anak[$id] ?? [] as $c) {
                if (--$sisa[$c] === 0) {
                    $antrian[] = $c;
                }
            }
        }

        foreach ($data as $id => [, , $f]) {
            if (isset($this->urut[$id])) {
                continue;
            }
            $this->urut[$id] = $indeks++;
            $this->tetua[$id] = [null, null];
            $this->foundation[$id] = false;
            $this->siklus[$id] = true;
        }
    }

    public function ada(int $id): bool
    {
        return isset($this->urut[$id]);
    }

    public function punyaSiklus(int $id): bool
    {
        return isset($this->siklus[$id]);
    }

    /** F anak hipotetik jantan × betina, dibulatkan ke $presisi desimal (sama dengan nilai yang disimpan di cache). */
    public function nilaiF(int $jantanId, int $betinaId, int $presisi = 5): float
    {
        if ($jantanId === $betinaId) {
            throw new InvalidArgumentException('Pasangan harus dua individu berbeda.');
        }
        $this->pastikanAda($jantanId);
        $this->pastikanAda($betinaId);

        return round(0.5 * $this->kekerabatan($jantanId, $betinaId), $presisi);
    }

    /** a(X,Y) — koefisien kekerabatan aditif. */
    public function kekerabatan(int $x, int $y): float
    {
        $this->pastikanAda($x);
        $this->pastikanAda($y);

        $ix = $this->urut[$x];
        $iy = $this->urut[$y];
        if ($ix < $iy) {
            [$x, $y, $ix, $iy] = [$y, $x, $iy, $ix];
        }
        if ($ix === $iy) {
            return 1.0 + $this->inbreeding($x);
        }

        $kunci = $ix * $this->n + $iy;
        if (isset($this->memoA[$kunci])) {
            return $this->memoA[$kunci];
        }

        [$s, $d] = $this->tetua[$x];
        $nilai = 0.0;
        if ($s !== null) {
            $nilai += $this->kekerabatan($s, $y);
        }
        if ($d !== null) {
            $nilai += $this->kekerabatan($d, $y);
        }

        return $this->memoA[$kunci] = $nilai / 2;
    }

    /** Koefisien inbreeding individu itu sendiri. */
    public function inbreeding(int $id): float
    {
        $this->pastikanAda($id);
        if (isset($this->memoF[$id])) {
            return $this->memoF[$id];
        }

        [$s, $d] = $this->tetua[$id];
        $f = ($s !== null && $d !== null) ? 0.5 * $this->kekerabatan($s, $d) : 0.0;

        return $this->memoF[$id] = $f;
    }

    /** Pecahan slot leluhur (pada N generasi) yang diketahui, 0..1. Foundation = lengkap; siklus = 0. */
    public function kepercayaan(int $id): float
    {
        $this->pastikanAda($id);
        if (isset($this->memoK[$id])) {
            return $this->memoK[$id];
        }
        if (isset($this->siklus[$id])) {
            return $this->memoK[$id] = 0.0;
        }

        [$diketahui, $total] = $this->slot($id, $this->generasiKepercayaan);

        return $this->memoK[$id] = $total === 0 ? 1.0 : $diketahui / $total;
    }

    public function kepercayaanPasangan(int $a, int $b): TingkatKepercayaan
    {
        return $this->tingkat(min($this->kepercayaan($a), $this->kepercayaan($b)));
    }

    public function tingkat(float $nilai): TingkatKepercayaan
    {
        return match (true) {
            $nilai >= $this->tinggiMinimal => TingkatKepercayaan::Tinggi,
            $nilai >= $this->sedangMinimal => TingkatKepercayaan::Sedang,
            default => TingkatKepercayaan::Rendah,
        };
    }

    /** $f HARUS sudah dibulatkan (pakai nilaiF()) agar cache dan hitung-langsung memberi label sama. */
    public static function label(float $f, float $amanDiBawah = 0.03125, float $berisikoDiAtas = 0.0625): LabelRisiko
    {
        return match (true) {
            $f < $amanDiBawah => LabelRisiko::Aman,
            $f > $berisikoDiAtas => LabelRisiko::Berisiko,
            default => LabelRisiko::Waspada,
        };
    }

    public function jumlahSel(): int
    {
        return count($this->memoA);
    }

    /** @return array{0:int,1:int} [diketahui, total] slot untuk $sisa generasi di atas $id */
    private function slot(int $id, int $sisa): array
    {
        if ($sisa === 0) {
            return [0, 0];
        }
        $total = (1 << ($sisa + 1)) - 2;
        [$s, $d] = $this->tetua[$id];

        if ($s === null && $d === null && $this->foundation[$id]) {
            return [$total, $total];
        }

        $diketahui = 0;
        foreach ([$s, $d] as $p) {
            if ($p === null) {
                continue;
            }
            $diketahui += 1 + $this->slot($p, $sisa - 1)[0];
        }

        return [$diketahui, $total];
    }

    private function pastikanAda(int $id): void
    {
        if (! isset($this->urut[$id])) {
            throw new InvalidArgumentException("Individu #{$id} tidak ada di data silsilah.");
        }
    }
}
