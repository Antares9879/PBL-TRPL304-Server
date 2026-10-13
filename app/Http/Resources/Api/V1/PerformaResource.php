<?php

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PerformaResource extends JsonResource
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
            'client_uuid' => $this->client_uuid,
            'domba_id' => $this->domba_id,
            'tanggal_catat' => $this->tanggal_catat?->format('Y-m-d') ?? $this->tanggal_catat,
            'berat' => $this->berat,
            'bcs_score' => $this->bcs_score,
            'catatan_kesehatan' => $this->catatan_kesehatan,
            'dicatat_oleh' => $this->dicatat_oleh,
            'created_at' => $this->created_at,
        ];
    }
}
