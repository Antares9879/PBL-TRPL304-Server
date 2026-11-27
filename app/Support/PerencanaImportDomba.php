<?php

namespace App\Support;

use DateTimeImmutable;

/**
 * Perencana impor seluruh file di memori (Fase B, murni PHP tanpa DB/Laravel).
 * Melakukan validasi per baris, deteksi duplikat, resolusi tetua, propagasi penolakan,
 * deteksi siklus silsilah, dan perhitungan level topologis untuk insert bertahap.
 */
final class PerencanaImportDomba
{
    /**
     * @param  list<array{baris: int, data: array<string, mixed>}>  $barisMentah
     * @param  array<string, true>  $tagAda  tag_id lowercase yang sudah ada di DB
     * @param  array<string, array{id: int, jenis_kelamin: string}>  $tetuaDb  tag_id lowercase => info tetua di DB
     * @return array{
     *     diterima: list<array{
     *         baris: int,
     *         level: int,
     *         data: array{
     *             tag_id: string,
     *             nama: ?string,
     *             jenis_kelamin: string,
     *             tanggal_lahir: string,
     *             ras: ?string,
     *             kandang: ?string,
     *             status: string,
     *             sire_tag_id: ?string,
     *             dam_tag_id: ?string,
     *             is_foundation_stock: bool
     *         },
     *         sire_tag_lower: ?string,
     *         dam_tag_lower: ?string
     *     }>,
     *     ditolak: list<array{baris: int, tag_id: ?string, kolom: ?string, alasan: string}>
     * }
     */
    public static function rencanakan(
        array $barisMentah,
        array $tagAda,
        array $tetuaDb,
        ?DateTimeImmutable $batasTanggalLahir = null
    ): array {
        $ditolakByBaris = [];
        $kandidatByBaris = [];
        $barisPertamaByTag = [];
        $semuaTagDiFile = [];

        // Langkah 1, 2, 3: Validasi kolom per baris, duplikat tag_id dalam file, dan tag_id sudah ada di DB.
        foreach ($barisMentah as $entri) {
            $baris = $entri['baris'];
            $hasil = AturanImportDomba::validasiBaris($entri['data'], $batasTanggalLahir);

            if (! $hasil['ok']) {
                $ditolakByBaris[$baris] = [
                    'baris' => $baris,
                    'tag_id' => $hasil['tag_id'],
                    'kolom' => $hasil['kolom'],
                    'alasan' => $hasil['alasan'],
                ];
                if ($hasil['tag_id'] !== null) {
                    $tagLower = mb_strtolower($hasil['tag_id']);
                    $semuaTagDiFile[$tagLower] ??= ['baris' => $baris, 'tag_id' => $hasil['tag_id']];
                }

                continue;
            }

            $data = $hasil['data'];
            $tagLower = mb_strtolower($data['tag_id']);
            $semuaTagDiFile[$tagLower] ??= ['baris' => $baris, 'tag_id' => $data['tag_id']];

            if (isset($barisPertamaByTag[$tagLower])) {
                $barisPertama = $barisPertamaByTag[$tagLower];
                $ditolakByBaris[$baris] = [
                    'baris' => $baris,
                    'tag_id' => $data['tag_id'],
                    'kolom' => 'tag_id',
                    'alasan' => "tag_id duplikat dengan baris {$barisPertama}",
                ];

                continue;
            }

            $barisPertamaByTag[$tagLower] = $baris;

            if (isset($tagAda[$tagLower])) {
                $ditolakByBaris[$baris] = [
                    'baris' => $baris,
                    'tag_id' => $data['tag_id'],
                    'kolom' => 'tag_id',
                    'alasan' => 'tag_id sudah terdaftar',
                ];

                continue;
            }

            $kandidatByBaris[$baris] = $data;
        }

        // Peta kandidat yang masih valid: tagLower => ['baris' => int, 'jenis_kelamin' => string]
        $kandidatByTag = [];
        foreach ($kandidatByBaris as $baris => $data) {
            $kandidatByTag[mb_strtolower($data['tag_id'])] = [
                'baris' => $baris,
                'jenis_kelamin' => $data['jenis_kelamin'],
            ];
        }

        // Langkah 4: Resolusi tetua (untuk baris yang masih valid).
        $tetuaInFileByBaris = []; // baris => ['sire' => ?barisTetua, 'dam' => ?barisTetua]
        foreach ($kandidatByBaris as $baris => $data) {
            $tagLower = mb_strtolower($data['tag_id']);
            $sireBaris = null;
            $damBaris = null;
            $gagal = null;

            foreach ([['sire_tag_id', 'jantan'], ['dam_tag_id', 'betina']] as [$kolomTetua, $kelaminWajib]) {
                $tagTetua = $data[$kolomTetua];
                if ($tagTetua === null) {
                    continue;
                }

                $tetuaLower = mb_strtolower($tagTetua);

                if ($tetuaLower === $tagLower) {
                    $gagal = [$kolomTetua, 'Domba tidak boleh menjadi tetua bagi dirinya sendiri'];
                    break;
                }

                if (isset($kandidatByTag[$tetuaLower])) {
                    $info = $kandidatByTag[$tetuaLower];
                    if ($info['jenis_kelamin'] !== $kelaminWajib) {
                        $gagal = [$kolomTetua, "{$kolomTetua} '{$tagTetua}' harus berjenis kelamin {$kelaminWajib}"];
                        break;
                    }
                    if ($kolomTetua === 'sire_tag_id') {
                        $sireBaris = $info['baris'];
                    } else {
                        $damBaris = $info['baris'];
                    }
                } elseif (isset($tetuaDb[$tetuaLower])) {
                    $infoDb = $tetuaDb[$tetuaLower];
                    if ($infoDb['jenis_kelamin'] !== $kelaminWajib) {
                        $gagal = [$kolomTetua, "{$kolomTetua} '{$tagTetua}' harus berjenis kelamin {$kelaminWajib}"];
                        break;
                    }
                } elseif (isset($semuaTagDiFile[$tetuaLower])) {
                    $barisTetua = $semuaTagDiFile[$tetuaLower]['baris'];
                    $gagal = [$kolomTetua, "tetua '{$tagTetua}' (baris {$barisTetua}) ditolak"];
                    break;
                } else {
                    $gagal = [$kolomTetua, "tetua '{$tagTetua}' tidak ditemukan"];
                    break;
                }
            }

            if ($gagal !== null) {
                $ditolakByBaris[$baris] = [
                    'baris' => $baris,
                    'tag_id' => $data['tag_id'],
                    'kolom' => $gagal[0],
                    'alasan' => $gagal[1],
                ];
                unset($kandidatByBaris[$baris], $kandidatByTag[$tagLower]);

                continue;
            }

            $tetuaInFileByBaris[$baris] = ['sire' => $sireBaris, 'dam' => $damBaris];
        }

        // Langkah 5: Propagasi penolakan sampai stabil (fixpoint).
        self::propagasiPenolakan($kandidatByBaris, $tetuaInFileByBaris, $ditolakByBaris);

        // Langkah 6: Deteksi siklus silsilah antar baris di file (DFS).
        $barisDalamSiklus = self::deteksiSiklus($kandidatByBaris, $tetuaInFileByBaris);
        foreach ($barisDalamSiklus as $baris) {
            if (! isset($kandidatByBaris[$baris])) {
                continue;
            }
            $ditolakByBaris[$baris] = [
                'baris' => $baris,
                'tag_id' => $kandidatByBaris[$baris]['tag_id'],
                'kolom' => null,
                'alasan' => 'siklus silsilah',
            ];
            unset($kandidatByBaris[$baris]);
        }

        // Propagasi ulang bila ada anak dari baris yang baru ditolak karena siklus.
        if ($barisDalamSiklus !== []) {
            self::propagasiPenolakan($kandidatByBaris, $tetuaInFileByBaris, $ditolakByBaris);
        }

        // Langkah 7: Hitung level topologis tiap baris yang diterima.
        $levels = [];
        $hitungLevel = function (int $baris) use (&$hitungLevel, &$levels, $tetuaInFileByBaris): int {
            if (isset($levels[$baris])) {
                return $levels[$baris];
            }

            $tetua = $tetuaInFileByBaris[$baris] ?? ['sire' => null, 'dam' => null];
            $maxParent = -1;
            if ($tetua['sire'] !== null) {
                $maxParent = max($maxParent, $hitungLevel($tetua['sire']));
            }
            if ($tetua['dam'] !== null) {
                $maxParent = max($maxParent, $hitungLevel($tetua['dam']));
            }

            return $levels[$baris] = $maxParent + 1;
        };

        $diterima = [];
        foreach ($kandidatByBaris as $baris => $data) {
            $diterima[] = [
                'baris' => $baris,
                'level' => $hitungLevel($baris),
                'data' => $data,
                'sire_tag_lower' => $data['sire_tag_id'] !== null ? mb_strtolower($data['sire_tag_id']) : null,
                'dam_tag_lower' => $data['dam_tag_id'] !== null ? mb_strtolower($data['dam_tag_id']) : null,
            ];
        }

        usort($diterima, static function (array $a, array $b): int {
            return ($a['level'] <=> $b['level']) ?: ($a['baris'] <=> $b['baris']);
        });

        ksort($ditolakByBaris);

        return [
            'diterima' => $diterima,
            'ditolak' => array_values($ditolakByBaris),
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $kandidatByBaris
     * @param  array<int, array{sire: ?int, dam: ?int}>  $tetuaInFileByBaris
     * @param  array<int, array{baris: int, tag_id: ?string, kolom: ?string, alasan: string}>  $ditolakByBaris
     */
    private static function propagasiPenolakan(
        array &$kandidatByBaris,
        array $tetuaInFileByBaris,
        array &$ditolakByBaris
    ): void {
        do {
            $berubah = false;
            foreach ($kandidatByBaris as $baris => $data) {
                $tetua = $tetuaInFileByBaris[$baris] ?? ['sire' => null, 'dam' => null];

                foreach ([['sire', 'sire_tag_id'], ['dam', 'dam_tag_id']] as [$kunci, $kolom]) {
                    $barisTetua = $tetua[$kunci];
                    if ($barisTetua !== null && ! isset($kandidatByBaris[$barisTetua])) {
                        $tagTetua = $data[$kolom];
                        $ditolakByBaris[$baris] = [
                            'baris' => $baris,
                            'tag_id' => $data['tag_id'],
                            'kolom' => $kolom,
                            'alasan' => "tetua '{$tagTetua}' (baris {$barisTetua}) ditolak",
                        ];
                        unset($kandidatByBaris[$baris]);
                        $berubah = true;
                        break;
                    }
                }
            }
        } while ($berubah);
    }

    /**
     * Kembalikan daftar nomor baris yang berada di dalam siklus silsilah.
     *
     * @param  array<int, array<string, mixed>>  $kandidatByBaris
     * @param  array<int, array{sire: ?int, dam: ?int}>  $tetuaInFileByBaris
     * @return list<int>
     */
    private static function deteksiSiklus(array $kandidatByBaris, array $tetuaInFileByBaris): array
    {
        $warna = []; // 0/unset = belum, 1 = sedang dikunjungi, 2 = selesai
        $dalamSiklus = [];
        $tumpukan = [];
        $posisiDiTumpukan = [];

        $dfs = function (int $baris) use (
            &$dfs,
            &$warna,
            &$dalamSiklus,
            &$tumpukan,
            &$posisiDiTumpukan,
            $kandidatByBaris,
            $tetuaInFileByBaris
        ): void {
            $warna[$baris] = 1;
            $posisiDiTumpukan[$baris] = count($tumpukan);
            $tumpukan[] = $baris;

            $tetua = $tetuaInFileByBaris[$baris] ?? ['sire' => null, 'dam' => null];
            foreach ([$tetua['sire'], $tetua['dam']] as $barisTetua) {
                if ($barisTetua === null || ! isset($kandidatByBaris[$barisTetua])) {
                    continue;
                }

                $statusTetua = $warna[$barisTetua] ?? 0;
                if ($statusTetua === 1) {
                    $mulai = $posisiDiTumpukan[$barisTetua];
                    $panjang = count($tumpukan);
                    for ($i = $mulai; $i < $panjang; $i++) {
                        $dalamSiklus[$tumpukan[$i]] = true;
                    }
                } elseif ($statusTetua === 0) {
                    $dfs($barisTetua);
                }
            }

            array_pop($tumpukan);
            unset($posisiDiTumpukan[$baris]);
            $warna[$baris] = 2;
        };

        foreach (array_keys($kandidatByBaris) as $baris) {
            if (($warna[$baris] ?? 0) === 0) {
                $dfs($baris);
            }
        }

        return array_keys($dalamSiklus);
    }
}
