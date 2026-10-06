<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * Menutup jalur update/delete lewat instance model (konsisten dengan GRANT SELECT, INSERT).
 * Catatan: query builder massal (Model::query()->update()/delete()) tidak memicu event;
 * penjaga sebenarnya tetap GRANT di level database.
 */
trait AppendOnly
{
    public static function bootAppendOnly(): void
    {
        static::updating(function (Model $model): never {
            throw new LogicException($model::class . ' bersifat append-only: update tidak diizinkan.');
        });

        static::deleting(function (Model $model): never {
            throw new LogicException($model::class . ' bersifat append-only: delete tidak diizinkan.');
        });
    }
}
