<?php

namespace App\Queries;

use App\Enums\ArahPedigree;
use Illuminate\Support\Facades\DB;

/**
 * SATU-SATUNYA tempat raw SQL untuk silsilah. Semua nilai masuk lewat binding (?), tidak pernah interpolasi.
 * UNION (bukan UNION ALL) membuang baris kembar per (id, sire_id, dam_id, depth); pedigree collapse tetap
 * menghasilkan satu baris per id setelah GROUP BY. Hasil BUKAN pohon: pohon dirakit di PedigreeTreeBuilder.
 */
final class PedigreeQuery
{
    /** Pengaman terakhir terhadap ledakan baris (keturunan). */
    private const BATAS_BARIS = 20000;

    private const SQL_LELUHUR = <<<'SQL'
        WITH RECURSIVE jalur (id, sire_id, dam_id, depth) AS (
            SELECT id, sire_id, dam_id, 0 FROM domba WHERE id = ?
            UNION
            SELECT d.id, d.sire_id, d.dam_id, j.depth + 1
            FROM domba d
            JOIN jalur j ON d.id = j.sire_id OR d.id = j.dam_id
            WHERE j.depth < ?
        )
        SELECT id, sire_id, dam_id, MIN(depth) AS jarak
        FROM jalur
        GROUP BY id, sire_id, dam_id
        ORDER BY jarak, id
        LIMIT ?
        SQL;

    private const SQL_KETURUNAN = <<<'SQL'
        WITH RECURSIVE jalur (id, sire_id, dam_id, depth) AS (
            SELECT id, sire_id, dam_id, 0 FROM domba WHERE id = ?
            UNION
            SELECT d.id, d.sire_id, d.dam_id, j.depth + 1
            FROM domba d
            JOIN jalur j ON d.sire_id = j.id OR d.dam_id = j.id
            WHERE j.depth < ?
        )
        SELECT id, sire_id, dam_id, MIN(depth) AS jarak
        FROM jalur
        GROUP BY id, sire_id, dam_id
        ORDER BY jarak, id
        LIMIT ?
        SQL;

    /**
     * Baris relasi (satu per id) dari akar sampai $kedalaman. Untuk keturunan ditelusuri SATU level lebih dalam,
     * hanya agar builder tahu apakah simpul di batas kedalaman masih punya anak (flag terpotong).
     *
     * @return list<array{id:int, sire_id:?int, dam_id:?int}>
     */
    public function relasi(int $akarId, ArahPedigree $arah, int $kedalaman): array
    {
        [$sql, $maks] = match ($arah) {
            ArahPedigree::Leluhur => [self::SQL_LELUHUR, $kedalaman],
            ArahPedigree::Keturunan => [self::SQL_KETURUNAN, $kedalaman + 1],
        };

        $baris = DB::select($sql, [$akarId, $maks, self::BATAS_BARIS]);

        return array_map(static fn (object $b): array => [
            'id' => (int) $b->id,
            'sire_id' => $b->sire_id === null ? null : (int) $b->sire_id,
            'dam_id' => $b->dam_id === null ? null : (int) $b->dam_id,
        ], $baris);
    }

    /**
     * Atribut tampilan untuk id yang benar-benar masuk pohon (satu query terikat, tanpa relasi Eloquent).
     *
     * @param  list<int>  $ids
     * @return array<int, array<string, mixed>> id => atribut
     */
    public function atribut(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $baris = DB::table('domba')
            ->whereIn('id', $ids)
            ->get(['id', 'tag_id', 'nama', 'jenis_kelamin', 'tanggal_lahir', 'ras', 'status', 'status_verifikasi', 'is_foundation_stock', 'sire_id', 'dam_id']);

        $hasil = [];
        foreach ($baris as $b) {
            $hasil[(int) $b->id] = [
                'id' => (int) $b->id,
                'tag_id' => $b->tag_id,
                'nama' => $b->nama,
                'jenis_kelamin' => $b->jenis_kelamin,
                'tanggal_lahir' => $b->tanggal_lahir === null ? null : substr((string) $b->tanggal_lahir, 0, 10),
                'ras' => $b->ras,
                'status' => $b->status,
                'status_verifikasi' => $b->status_verifikasi,
                'is_foundation_stock' => (bool) $b->is_foundation_stock,
                'sire_id' => $b->sire_id === null ? null : (int) $b->sire_id,
                'dam_id' => $b->dam_id === null ? null : (int) $b->dam_id,
            ];
        }

        return $hasil;
    }
}
