<?php

namespace App\Policies;

use App\Models\ImportJob;
use App\Models\User;

/**
 * Status & daftar error import (GET domba/import/{job}/status|errors): admin saja.
 * Sengaja TIDAK dibatasi ke admin pembuat job (user_id) — sesuai konvensi "view: admin".
 * Bila nanti ada banyak admin dan detail_gagal memuat data sensitif, ganti ke
 * `$user->isAdmin() && $job->user_id === $user->id`.
 */
class ImportJobPolicy
{
    public function view(User $user, ImportJob $job): bool
    {
        return $user->isAdmin();
    }
}
