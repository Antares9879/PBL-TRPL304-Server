<?php

namespace Database\Seeders\Support;

use RuntimeException;

/**
 * Data simulasi & akun uji tidak boleh masuk production (konvensi 2.19 poin 12).
 * Melempar exception (bukan sekadar return) agar DatabaseSeeder ikut berhenti.
 */
trait HanyaNonProduction
{
    protected function pastikanBukanProduction(): void
    {
        if (app()->environment('production')) {
            throw new RuntimeException(static::class . ' tidak boleh dijalankan di environment production.');
        }
    }
}
