<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RiwayatPerkawinan extends Model
{
    use HasFactory;

    protected $table = 'riwayat_perkawinan';

    /** `dilaporkan_oleh` tidak fillable: diisi dari user terautentikasi di Service. */
    protected $fillable = [
        'sire_id',
        'dam_id',
        'blok_kandang',
        'tanggal_kawin',
        'tanggal_kelahiran',
        'kondisi_induk',
    ];

    protected function casts(): array
    {
        return [
            'tanggal_kawin' => 'date:Y-m-d',
            'tanggal_kelahiran' => 'date:Y-m-d',
        ];
    }

    public function sire(): BelongsTo
    {
        return $this->belongsTo(Domba::class, 'sire_id');
    }

    public function dam(): BelongsTo
    {
        return $this->belongsTo(Domba::class, 'dam_id');
    }

    public function anak(): HasMany
    {
        return $this->hasMany(Domba::class, 'riwayat_perkawinan_id');
    }

    public function pelapor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dilaporkan_oleh');
    }
}
