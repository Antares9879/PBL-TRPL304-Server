<?php

namespace App\Models;

use App\Enums\JenisKelamin;
use App\Enums\StatusDomba;
use App\Enums\StatusVerifikasi;
use App\Enums\SumberEntri;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Domba extends Model
{
    use HasFactory;

    protected $table = 'domba';

    /**
     * Tidak fillable (set eksplisit di Service): sire_id, dam_id, is_foundation_stock,
     * status_verifikasi, sumber_entri, status, riwayat_perkawinan_id.
     */
    protected $fillable = [
        'tag_id',
        'nama',
        'jenis_kelamin',
        'tanggal_lahir',
        'ras',
        'kandang',
    ];

    protected function casts(): array
    {
        return [
            'jenis_kelamin' => JenisKelamin::class,
            'status' => StatusDomba::class,
            'status_verifikasi' => StatusVerifikasi::class,
            'sumber_entri' => SumberEntri::class,
            'is_foundation_stock' => 'boolean',
            'tanggal_lahir' => 'date:Y-m-d',
        ];
    }

    public function sire(): BelongsTo
    {
        return $this->belongsTo(self::class, 'sire_id');
    }

    public function dam(): BelongsTo
    {
        return $this->belongsTo(self::class, 'dam_id');
    }

    /** Perkawinan yang melahirkan domba ini (domba = anak). */
    public function riwayatPerkawinan(): BelongsTo
    {
        return $this->belongsTo(RiwayatPerkawinan::class, 'riwayat_perkawinan_id');
    }

    public function performa(): HasMany
    {
        return $this->hasMany(PerformaDomba::class, 'domba_id');
    }

    public function skorPerforma(): HasOne
    {
        return $this->hasOne(SkorPerforma::class, 'domba_id');
    }
}
