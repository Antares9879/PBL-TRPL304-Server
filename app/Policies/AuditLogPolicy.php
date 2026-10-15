<?php

namespace App\Policies;

use App\Models\User;

/**
 * Audit log bersifat append-only dan hanya dibaca admin. Tidak ada ability create/update/delete:
 * penulisan hanya lewat AuditLogger (Support), tidak pernah dari request pengguna.
 */
class AuditLogPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin();
    }
}
