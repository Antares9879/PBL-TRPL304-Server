<?php

namespace App\Support;

use App\Enums\ArahPedigree;
use App\Enums\KelengkapanSilsilah;
use InvalidArgumentException;
use LogicException;

/**
 * Perakit pohon silsilah, murni PHP (tanpa Laravel/DB) → bisa diuji terisolasi.
 * Dua tahap supaya atribut hanya diambil untuk simpul yang benar-benar masuk pohon:
 *   1) kerangka(): pilih simpul & bentuk pohon dari graf id (+ batas kedalaman & batas simpul)
 *   2) lengkapi(): isi atribut + kelengkapan_data per simpul
 * Individu yang sama muncul di tiap cabang yang memuatnya (pedigree collapse). Jumlah simpul dihitung per kemunculan.
 */
final class PedigreeTreeBuilder
{
    /**
     * @param  list<array{id:int, sire_id:?int, dam_id:?int}>  $baris
     * @return array{kerangka: array<string,mixed>, jumlah: int, terpotong: bool, ids: list<int>}
     */
    public function kerangka(array $baris, int $akarId, ArahPedigree $arah, int $kedalaman, int $batasSimpul): array
    {
        if ($kedalaman < 1 || $batasSimpul < 1) {
            throw new InvalidArgumentException('kedalaman dan batasSimpul minimal 1.');
        }

        $peta = [];
        foreach ($baris as $b) {
            $peta[$b['id']] = ['sire_id' => $b['sire_id'], 'dam_id' => $b['dam_id']];
        }
        ksort($peta);

        return $arah === ArahPedigree::Leluhur
            ? $this->kerangkaLeluhur($peta, $akarId, $kedalaman, $batasSimpul)
            : $this->kerangkaKeturunan($peta, $akarId, $kedalaman, $batasSimpul);
    }

    /**
     * @param  array<string,mixed>  $kerangka
     * @param  array<int, array<string,mixed>>  $atribut
     * @return array<string,mixed>
     */
    public function lengkapi(array $kerangka, array $atribut): array
    {
        $a = $atribut[$kerangka['id']] ?? throw new LogicException('Atribut domba #'.$kerangka['id'].' tidak ditemukan.');

        $simpul = [
            'id' => $a['id'],
            'tag_id' => $a['tag_id'],
            'nama' => $a['nama'],
            'jenis_kelamin' => $a['jenis_kelamin'],
            'tanggal_lahir' => $a['tanggal_lahir'],
            'ras' => $a['ras'],
            'status' => $a['status'],
            'status_verifikasi' => $a['status_verifikasi'],
            'kelengkapan_data' => KelengkapanSilsilah::dari($a['sire_id'], $a['dam_id'], (bool) $a['is_foundation_stock'])->value,
            'terpotong' => $kerangka['terpotong'],
        ];

        if (array_key_exists('anak', $kerangka)) {
            $simpul['anak'] = array_map(fn (array $c): array => $this->lengkapi($c, $atribut), $kerangka['anak']);
        } else {
            $simpul['sire'] = $kerangka['sire'] === null ? null : $this->lengkapi($kerangka['sire'], $atribut);
            $simpul['dam'] = $kerangka['dam'] === null ? null : $this->lengkapi($kerangka['dam'], $atribut);
        }

        return $simpul;
    }

    // ------------------------------------------------------------------ leluhur

    private function kerangkaLeluhur(array $peta, int $akarId, int $kedalaman, int $batas): array
    {
        $ctx = ['jumlah' => 0, 'potong' => false, 'ids' => []];
        $pohon = $this->leluhur($peta, $akarId, 0, $kedalaman, $batas, $ctx);

        return ['kerangka' => $pohon, 'jumlah' => $ctx['jumlah'], 'terpotong' => $ctx['potong'], 'ids' => array_keys($ctx['ids'])];
    }

    private function leluhur(array $peta, int $id, int $depth, int $maks, int $batas, array &$ctx): array
    {
        $ctx['jumlah']++;
        $ctx['ids'][$id] = true;

        $tetua = ['sire' => $peta[$id]['sire_id'] ?? null, 'dam' => $peta[$id]['dam_id'] ?? null];
        $simpul = ['id' => $id, 'terpotong' => false, 'sire' => null, 'dam' => null];

        if ($tetua['sire'] === null && $tetua['dam'] === null) {
            return $simpul;
        }
        if ($depth >= $maks) {
            $simpul['terpotong'] = true;
            $ctx['potong'] = true;

            return $simpul;
        }

        foreach ($tetua as $peran => $tetuaId) {
            if ($tetuaId === null) {
                continue;
            }
            if ($ctx['jumlah'] >= $batas) {
                $simpul['terpotong'] = true;
                $ctx['potong'] = true;

                continue;
            }
            $simpul[$peran] = $this->leluhur($peta, $tetuaId, $depth + 1, $maks, $batas, $ctx);
        }

        return $simpul;
    }

    // ---------------------------------------------------------------- keturunan

    private function kerangkaKeturunan(array $peta, int $akarId, int $kedalaman, int $batas): array
    {
        $anakDari = [];
        foreach ($peta as $id => $t) {          // $peta sudah ksort → anak terurut naik
            foreach ([$t['sire_id'], $t['dam_id']] as $tetuaId) {
                if ($tetuaId !== null && $tetuaId !== $id) {
                    $anakDari[$tetuaId][$id] = true;   // keyed: sire == dam tidak menggandakan anak
                }
            }
        }

        // BFS: level dangkal terisi utuh lebih dulu bila terkena batas simpul
        $nodes = [['id' => $akarId, 'depth' => 0, 'anak' => [], 'terpotong' => false]];
        $antrian = [0];
        $jumlah = 1;
        $potong = false;

        while ($antrian !== []) {
            $i = array_shift($antrian);
            $anakIds = array_keys($anakDari[$nodes[$i]['id']] ?? []);
            if ($anakIds === []) {
                continue;
            }
            if ($nodes[$i]['depth'] >= $kedalaman) {
                $nodes[$i]['terpotong'] = true;
                $potong = true;

                continue;
            }
            foreach ($anakIds as $anakId) {
                if ($jumlah >= $batas) {
                    $nodes[$i]['terpotong'] = true;
                    $potong = true;

                    break;
                }
                $nodes[] = ['id' => $anakId, 'depth' => $nodes[$i]['depth'] + 1, 'anak' => [], 'terpotong' => false];
                $j = array_key_last($nodes);
                $nodes[$i]['anak'][] = $j;
                $antrian[] = $j;
                $jumlah++;
            }
        }

        return [
            'kerangka' => $this->sarang($nodes, 0),
            'jumlah' => $jumlah,
            'terpotong' => $potong,
            'ids' => array_values(array_unique(array_column($nodes, 'id'))),
        ];
    }

    private function sarang(array $nodes, int $i): array
    {
        return [
            'id' => $nodes[$i]['id'],
            'terpotong' => $nodes[$i]['terpotong'],
            'anak' => array_map(fn (int $j): array => $this->sarang($nodes, $j), $nodes[$i]['anak']),
        ];
    }
}
