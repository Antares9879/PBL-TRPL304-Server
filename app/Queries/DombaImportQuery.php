<?php

namespace App\Queries;

use Illuminate\Support\Facades\DB;

/**
 * Satu-satunya tempat akses DB/query builder untuk fitur impor data domba.
 */
class DombaImportQuery
{
    private const CHUNK_WHERE_IN = 500;

    /**
     * Ambil tag_id yang sudah ada di tabel domba (dikembalikan dalam huruf kecil sebagai kunci).
     *
     * @param  list<string>  $tagList
     * @return array<string, true>
     */
    public function tagSudahAda(array $tagList): array
    {
        if ($tagList === []) {
            return [];
        }

        $ada = [];
        foreach (array_chunk(array_values(array_unique($tagList)), self::CHUNK_WHERE_IN) as $chunk) {
            $rows = DB::table('domba')
                ->whereIn('tag_id', $chunk)
                ->get(['tag_id']);

            foreach ($rows as $row) {
                if ($row->tag_id !== null) {
                    $ada[mb_strtolower((string) $row->tag_id)] = true;
                }
            }
        }

        return $ada;
    }

    /**
     * Ambil id dan jenis_kelamin domba di DB berdasarkan tag_id (kunci lowercase).
     *
     * @param  list<string>  $tagList
     * @return array<string, array{id: int, jenis_kelamin: string}>
     */
    public function tetuaDariTag(array $tagList): array
    {
        if ($tagList === []) {
            return [];
        }

        $peta = [];
        foreach (array_chunk(array_values(array_unique($tagList)), self::CHUNK_WHERE_IN) as $chunk) {
            $rows = DB::table('domba')
                ->whereIn('tag_id', $chunk)
                ->get(['id', 'tag_id', 'jenis_kelamin']);

            foreach ($rows as $row) {
                if ($row->tag_id !== null) {
                    $peta[mb_strtolower((string) $row->tag_id)] = [
                        'id' => (int) $row->id,
                        'jenis_kelamin' => (string) $row->jenis_kelamin,
                    ];
                }
            }
        }

        return $peta;
    }

    /**
     * Sisipkan batch baris ke tabel domba.
     *
     * @param  list<array<string, mixed>>  $rows
     */
    public function insertBatch(array $rows): void
    {
        if ($rows === []) {
            return;
        }

        DB::table('domba')->insert($rows);
    }

    /**
     * Sisipkan satu baris ke tabel domba dan kembalikan id-nya.
     *
     * @param  array<string, mixed>  $row
     */
    public function insertSatuBaris(array $row): int
    {
        return (int) DB::table('domba')->insertGetId($row);
    }

    /**
     * Ambil peta tag_id (lowercase) => id untuk sekumpulan tag_id yang baru disisipkan.
     *
     * @param  list<string>  $tagList
     * @return array<string, int>
     */
    public function petaTagKeId(array $tagList): array
    {
        if ($tagList === []) {
            return [];
        }

        $peta = [];
        foreach (array_chunk(array_values(array_unique($tagList)), self::CHUNK_WHERE_IN) as $chunk) {
            $rows = DB::table('domba')
                ->whereIn('tag_id', $chunk)
                ->get(['id', 'tag_id']);

            foreach ($rows as $row) {
                if ($row->tag_id !== null) {
                    $peta[mb_strtolower((string) $row->tag_id)] = (int) $row->id;
                }
            }
        }

        return $peta;
    }
}
