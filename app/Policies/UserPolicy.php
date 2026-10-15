<?php

namespace App\Policies;

use App\Models\User;

/**
 * Manajemen akun: admin saja untuk semua aksi. Tidak ada `delete` (akun app tidak punya DELETE
 * pada users; penonaktifan lewat kolom status).
 *
 * Aturan yang bergantung pada ISI request (admin tidak boleh menonaktifkan/menurunkan role akunnya
 * sendiri, minimal satu admin aktif) tidak bisa diputuskan di sini karena policy tidak melihat payload
 * → letakkan di UserService.
 */
class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin();
    }

    public function view(User $user, User $target): bool
    {
        return $user->isAdmin();
    }

    public function create(User $user): bool
    {
        return $user->isAdmin();
    }

    public function update(User $user, User $target): bool
    {
        return $user->isAdmin();
    }
}
