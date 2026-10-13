<?php

namespace App\Queries;

use Illuminate\Support\Facades\DB;

class PedigreeQuery
{
    /**
     * @param  string  $arah  'leluhur' atau 'keturunan'
     */
    public function getPedigree(int $dombaId, string $arah = 'leluhur', int $kedalaman = 4): array
    {
        $kedalaman = min($kedalaman, 6);

        if ($arah === 'leluhur') {
            return $this->getLeluhur($dombaId, $kedalaman);
        } else {
            return $this->getKeturunan($dombaId, $kedalaman);
        }
    }

    private function getLeluhur(int $dombaId, int $maxDepth): array
    {
        // Parameter binding protects against SQL injection
        $query = '
            WITH RECURSIVE Ancestors AS (
                SELECT id, tag_id, nama, sire_id, dam_id, 1 AS depth
                FROM domba
                WHERE id = ?
                
                UNION ALL
                
                SELECT d.id, d.tag_id, d.nama, d.sire_id, d.dam_id, a.depth + 1
                FROM domba d
                INNER JOIN Ancestors a ON d.id = a.sire_id OR d.id = a.dam_id
                WHERE a.depth < ?
            )
            SELECT * FROM Ancestors;
        ';

        $results = DB::select($query, [$dombaId, $maxDepth]);

        // Transform linear result to nested structure
        return $this->buildLeluhurTree($results, $dombaId, 1, $maxDepth);
    }

    private function buildLeluhurTree(array $results, $currentId, $currentDepth, $maxDepth): ?array
    {
        if ($currentDepth > $maxDepth) {
            return null;
        }

        $node = collect($results)->firstWhere('id', $currentId);
        if (! $node) {
            return null;
        }

        return [
            'id' => $node->id,
            'tag_id' => $node->tag_id,
            'nama' => $node->nama,
            'sire' => $node->sire_id ? $this->buildLeluhurTree($results, $node->sire_id, $currentDepth + 1, $maxDepth) : null,
            'dam' => $node->dam_id ? $this->buildLeluhurTree($results, $node->dam_id, $currentDepth + 1, $maxDepth) : null,
        ];
    }

    private function getKeturunan(int $dombaId, int $maxDepth): array
    {
        $query = '
            WITH RECURSIVE Descendants AS (
                SELECT id, tag_id, nama, sire_id, dam_id, 1 AS depth
                FROM domba
                WHERE id = ?
                
                UNION ALL
                
                SELECT d.id, d.tag_id, d.nama, d.sire_id, d.dam_id, a.depth + 1
                FROM domba d
                INNER JOIN Descendants a ON d.sire_id = a.id OR d.dam_id = a.id
                WHERE a.depth < ?
            )
            SELECT * FROM Descendants;
        ';

        $results = DB::select($query, [$dombaId, $maxDepth]);

        // Transform linear result to nested structure
        return $this->buildKeturunanTree($results, $dombaId, 1, $maxDepth);
    }

    private function buildKeturunanTree(array $results, $currentId, $currentDepth, $maxDepth): ?array
    {
        if ($currentDepth > $maxDepth) {
            return null;
        }

        $node = collect($results)->firstWhere('id', $currentId);
        if (! $node) {
            return null;
        }

        $anakRows = collect($results)->filter(function ($row) use ($currentId) {
            return $row->sire_id == $currentId || $row->dam_id == $currentId;
        });

        $anak = [];
        foreach ($anakRows as $anakRow) {
            $anakNode = $this->buildKeturunanTree($results, $anakRow->id, $currentDepth + 1, $maxDepth);
            if ($anakNode) {
                $anak[] = $anakNode;
            }
        }

        return [
            'id' => $node->id,
            'tag_id' => $node->tag_id,
            'nama' => $node->nama,
            'anak' => $anak,
        ];
    }
}
