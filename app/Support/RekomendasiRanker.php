<?php

namespace App\Support;

use App\Enums\ProfilBobot;
use InvalidArgumentException;

/**
 * Indeks gabungan, urutan, dan kursor keyset untuk Mode 2 & 3 — murni PHP.
 *
 * Kunci urut (naik) = [kelompok, -indeks×10⁴, F×10⁵, id]:
 *   Mode 2: [0, 0, F, id]                       → F naik, lalu id naik
 *   Mode 3: berindeks [0, -indeks, F, id]       → indeks turun, lalu F naik, lalu id naik
 *           tanpa indeks (skor tidak cukup) [1, 0, F, id] → SETELAH semua yang berindeks, F naik
 * Semuanya bilangan bulat → tidak ada galat pembulatan float di kursor.
 */
final class RekomendasiRanker
{
    public static function fNormal(float $f, float $fMaks = 0.25): float
    {
        return min(max($f, 0.0) / $fMaks, 1.0);
    }

    /** null bila skor pasangan tidak ada (salah satu tidak cukup): tidak pernah diisi 0 / 0,5 diam-diam. */
    public static function indeks(float $f, ?float $skorPasangan, ProfilBobot $profil, float $fMaks = 0.25): ?float
    {
        if ($skorPasangan === null) {
            return null;
        }

        return round(
            $profil->bobotKekerabatan() * (1 - self::fNormal($f, $fMaks)) + $profil->bobotPerforma() * $skorPasangan,
            4,
        );
    }

    /** @return array{0:int,1:int,2:int,3:int} */
    public static function kunci(int $domba, float $f, ?float $indeks, bool $gabungan): array
    {
        $fInt = (int) round($f * 100000);
        if (! $gabungan) {
            return [0, 0, $fInt, $domba];
        }

        return $indeks === null
            ? [1, 0, $fInt, $domba]
            : [0, -((int) round($indeks * 10000)), $fInt, $domba];
    }

    /**
     * @param  list<array{domba_id:int, nilai_f:float, indeks_gabungan?:?float}>  $item
     * @param  ?array{0:int,1:int,2:int,3:int}  $kursor  kunci item terakhir halaman sebelumnya
     * @return array{items:list<array<string,mixed>>, terakhir:?array{0:int,1:int,2:int,3:int}, ada_lagi:bool}
     */
    public static function halaman(array $item, bool $gabungan, ?array $kursor, int $limit): array
    {
        $berkunci = [];
        foreach ($item as $i) {
            $berkunci[] = [self::kunci($i['domba_id'], $i['nilai_f'], $i['indeks_gabungan'] ?? null, $gabungan), $i];
        }
        usort($berkunci, fn (array $a, array $b): int => $a[0] <=> $b[0]);

        if ($kursor !== null) {
            $berkunci = array_values(array_filter($berkunci, fn (array $x): bool => $x[0] > $kursor));
        }

        $adaLagi = count($berkunci) > $limit;
        $potong = array_slice($berkunci, 0, $limit);

        return [
            'items' => array_map(fn (array $x): array => $x[1], $potong),
            'terakhir' => $potong === [] ? null : $potong[array_key_last($potong)][0],
            'ada_lagi' => $adaLagi,
        ];
    }

    /** Kursor opaque (base64url JSON) terikat pada konteks (mode|profil) agar tidak dipakai lintas mode. */
    public static function encodeKursor(array $kunci, string $konteks): string
    {
        return rtrim(strtr(base64_encode(json_encode(['k' => $kunci, 'c' => $konteks], JSON_THROW_ON_ERROR)), '+/', '-_'), '=');
    }

    /** @return array{0:int,1:int,2:int,3:int} */
    public static function decodeKursor(string $kursor, string $konteks): array
    {
        $mentah = base64_decode(strtr($kursor, '-_', '+/'), true);
        $data = $mentah === false ? null : json_decode($mentah, true);

        if (! is_array($data) || ($data['c'] ?? null) !== $konteks
            || ! is_array($data['k'] ?? null) || count($data['k']) !== 4) {
            throw new InvalidArgumentException('Kursor tidak valid untuk permintaan ini.');
        }
        foreach ($data['k'] as $v) {
            if (! is_int($v)) {
                throw new InvalidArgumentException('Kursor tidak valid untuk permintaan ini.');
            }
        }

        return array_values($data['k']);
    }
}
