<?php

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PerkawinanResource extends JsonResource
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
            'sire_id' => $this->sire_id,
            'dam_id' => $this->dam_id,
            'blok_kandang' => $this->blok_kandang,
            'tanggal_kawin' => $this->tanggal_kawin?->format('Y-m-d') ?? $this->tanggal_kawin,
            'tanggal_kelahiran' => $this->tanggal_kelahiran?->format('Y-m-d') ?? $this->tanggal_kelahiran,
            'kondisi_induk' => $this->kondisi_induk,
            'dilaporkan_oleh' => $this->dilaporkan_oleh,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
