<?php

namespace App\Policies;

use App\Models\Domba;
use App\Models\User;

/**
 * Otorisasi level-record untuk Modul 1.
 *  - Semua role terautentikasi: lihat daftar/detail & membuat entri (entri peternak → pending).
 *  - Admin saja: ubah, verifikasi (termasuk bulk-verify, dicek per record), nonaktifkan.
 *
 * Policy hanya memeriksa SIAPA yang boleh. Aturan keadaan data (mis. hanya yang berstatus pending
 * yang bisa diverifikasi, domba non_aktif tidak bisa dinonaktifkan lagi) ada di DombaService.
 * Kandang TIDAK membatasi akses (kandang_tugas hanya label informasional).
 */
class DombaPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Domba $domba): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, Domba $domba): bool
    {
        return $user->isAdmin();
    }

    public function verify(User $user, Domba $domba): bool
    {
        return $user->isAdmin();
    }

    public function deactivate(User $user, Domba $domba): bool
    {
        return $user->isAdmin();
    }
}
