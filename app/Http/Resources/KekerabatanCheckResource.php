<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Resource atas array hasil KekerabatanService::cek(); hanya tiga field kontrak (sumber ada di meta). */
class KekerabatanCheckResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'nilai_f' => $this->resource['nilai_f'],
            'label_risiko' => $this->resource['label_risiko'],
            'tingkat_kepercayaan_data' => $this->resource['tingkat_kepercayaan_data'],
        ];
    }
}
