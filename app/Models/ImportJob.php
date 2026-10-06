<?php

namespace App\Models;

use App\Enums\StatusImportJob;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ImportJob extends Model
{
    use HasUuids;

    protected $table = 'import_job';

    /** Seluruh kolom diisi server/job, bukan input request. */
    protected $fillable = [
        'user_id',
        'status',
        'total_baris',
        'berhasil',
        'gagal',
        'detail_gagal',
    ];

    protected function casts(): array
    {
        return [
            'status'       => StatusImportJob::class,
            'total_baris'  => 'integer',
            'berhasil'     => 'integer',
            'gagal'        => 'integer',
            'detail_gagal' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
