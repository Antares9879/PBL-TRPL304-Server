<?php

namespace App\Services;

use App\Exceptions\AkunNonaktifException;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

class AuthService
{
    /**
     * Attempt to authenticate a user with email and password.
     *
     * @throws AkunNonaktifException password benar tetapi akun non_aktif (403). Dicek SETELAH password terbukti benar
     *                               agar status akun tidak bocor ke penebak password (password salah tetap 401 generik).
     */
    public function attemptLogin(string $email, string $password): ?User
    {
        // Find user by email
        $user = User::where('email', $email)->first();

        // Check if user exists and password is correct
        if (! $user || ! Hash::check($password, $user->password)) {
            // Log failed login attempt
            AuditLogger::log(
                action: 'login_failed',
                objectTable: 'users',
                objectId: $user?->id,
                result: 'failed',
                detail: ['email' => $email],
                actorUserId: $user?->id
            );

            return null;
        }

        if (! $user->isAktif()) {
            AuditLogger::log(
                action: 'login_failed',
                objectTable: 'users',
                objectId: $user->id,
                result: 'failed',
                detail: ['email' => $email, 'alasan' => 'akun_nonaktif'],
                actorUserId: $user->id
            );

            throw new AkunNonaktifException;
        }

        // Log successful login
        AuditLogger::log(
            action: 'login',
            objectTable: 'users',
            objectId: $user->id,
            result: 'success',
            detail: ['email' => $email],
            actorUserId: $user->id
        );

        return $user;
    }

    /**
     * Revoke the current access token for the user.
     *
     * @throws \RuntimeException if no active token found
     */
    public function revokeToken(User $user): void
    {
        $currentToken = $user->currentAccessToken();

        // Defensive check - should not be null in normal authenticated flow
        if (! $currentToken) {
            throw new \RuntimeException('No active token to revoke');
        }

        $currentToken->delete();

        // Log logout action
        AuditLogger::log(
            action: 'logout',
            objectTable: 'users',
            objectId: $user->id,
            result: 'success',
            actorUserId: $user->id
        );
    }
}
