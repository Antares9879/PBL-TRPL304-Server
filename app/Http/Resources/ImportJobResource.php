<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ImportJobResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $berhasil = (int) $this->berhasil;
        $gagal = (int) $this->gagal;

        return [
            'job_id' => $this->id,
            'status' => $this->status->value,
            'total_baris' => $this->total_baris,
            'berhasil' => $berhasil,
            'gagal' => $gagal,
            'baris_diproses' => $berhasil + $gagal,
            'detail_gagal_url' => "/domba/import/{$this->id}/errors",
        ];
    }
}
