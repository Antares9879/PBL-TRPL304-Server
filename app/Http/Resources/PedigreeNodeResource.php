<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Resource atas array simpul dari PedigreeService (bukan model): daftar putih field, tanpa sentuh relasi Eloquent. */
class PedigreeNodeResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $n = $this->resource;

        $out = [
            'id' => $n['id'],
            'tag_id' => $n['tag_id'],
            'nama' => $n['nama'],
            'jenis_kelamin' => $n['jenis_kelamin'],
            'tanggal_lahir' => $n['tanggal_lahir'],
            'ras' => $n['ras'],
            'status' => $n['status'],
            'status_verifikasi' => $n['status_verifikasi'],
            'kelengkapan_data' => $n['kelengkapan_data'],
            'terpotong' => $n['terpotong'],
        ];

        if (array_key_exists('anak', $n)) {
            $out['anak'] = array_map(fn (array $c): array => (new self($c))->toArray($request), $n['anak']);
        } else {
            $out['sire'] = $n['sire'] === null ? null : (new self($n['sire']))->toArray($request);
            $out['dam'] = $n['dam'] === null ? null : (new self($n['dam']))->toArray($request);
        }

        return $out;
    }
}
