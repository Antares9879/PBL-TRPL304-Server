<?php

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class DombaResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'tag_id' => $this->tag_id,
            'nama' => $this->nama,
            'jenis_kelamin' => $this->jenis_kelamin?->value ?? $this->jenis_kelamin,
            'tanggal_lahir' => $this->tanggal_lahir?->format('Y-m-d') ?? $this->tanggal_lahir,
            'ras' => $this->ras,
            'kandang' => $this->kandang,
            'status' => $this->status?->value ?? $this->status,
            'status_verifikasi' => $this->status_verifikasi?->value ?? $this->status_verifikasi,
            'sumber_entri' => $this->sumber_entri?->value ?? $this->sumber_entri,
            'is_foundation_stock' => $this->is_foundation_stock,
            'sire_id' => $this->sire_id,
            'dam_id' => $this->dam_id,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
