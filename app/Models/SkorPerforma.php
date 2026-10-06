<?php

namespace App\Models;

use App\Enums\CatatanAgregasi;
use App\Enums\StatusDataPerforma;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SkorPerforma extends Model
{
    protected $table = 'skor_performa';

    protected $primaryKey = 'domba_id';

    public $incrementing = false;

    public $timestamps = false;

    /** Seluruh kolom dihitung server (bukan input request). */
    protected $fillable = [
        'domba_id',
        'skor_performa',
        'status_data',
        'catatan_agregasi',
        'terakhir_dihitung',
    ];

    protected function casts(): array
    {
        return [
            'skor_performa'     => 'float',
            'status_data'       => StatusDataPerforma::class,
            'catatan_agregasi'  => CatatanAgregasi::class,
            'terakhir_dihitung' => 'datetime',
        ];
    }

    /**
     * Kolom hanya DEFAULT CURRENT_TIMESTAMP (tanpa ON UPDATE), jadi tanpa hook ini
     * updateOrCreate() akan membiarkan terakhir_dihitung basi.
     */
    protected static function booted(): void
    {
        static::saving(function (self $model): void {
            $model->terakhir_dihitung = now();
        });
    }

    public function domba(): BelongsTo
    {
        return $this->belongsTo(Domba::class, 'domba_id');
    }
}
