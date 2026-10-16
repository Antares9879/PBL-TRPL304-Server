<?php

namespace App\Models;

use App\Models\Concerns\AppendOnly;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PerformaDomba extends Model
{
    use AppendOnly, HasFactory;

    protected $table = 'performa_domba';

    /** Tabel hanya punya created_at (append-only). */
    public const UPDATED_AT = null;

    /** `dicatat_oleh` tidak fillable: wajib diisi dari user terautentikasi di Service. */
    protected $fillable = [
        'client_uuid',
        'domba_id',
        'tanggal_catat',
        'berat',
        'bcs_score',
        'catatan_kesehatan',
    ];

    protected function casts(): array
    {
        return [
            'tanggal_catat' => 'date:Y-m-d',
            'berat' => 'float',
            'bcs_score' => 'float',
        ];
    }

    public function domba(): BelongsTo
    {
        return $this->belongsTo(Domba::class, 'domba_id');
    }

    public function pencatat(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dicatat_oleh');
    }
}
