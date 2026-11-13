<?php

namespace App\Http\Resources;

use App\Queries\UserEntriQuery;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Bentuk pengguna untuk Modul 8 (admin). SENGAJA terpisah dari UserResource (login/me) agar kontrak Auth tidak berubah.
 * `rincian_entri` dilampirkan UserService::lampirkanEntri() (agregat per halaman, bukan per baris → tanpa N+1).
 */
class UserManajemenResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $rincian = $this->resource->getAttribute('rincian_entri') ?? UserEntriQuery::NOL;

        return [
            'id' => $this->id,
            'nama' => $this->nama,
            'email' => $this->email,
            'role' => $this->role->value,
            'kandang_tugas' => $this->kandang_tugas,
            'status' => $this->status->value,
            'jumlah_entri' => array_sum($rincian),
            'rincian_entri' => $rincian,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
