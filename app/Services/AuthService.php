<?php

namespace App\Services;

use App\Exceptions\AkunNonaktifException;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Hash;

class AuthService
{
    /** Cadangan bila konfigurasi `sanctum.masa_token_hari` tidak memuat role pengguna: pilih yang terpendek (aman). */
    private const MASA_TOKEN_CADANGAN_HARI = 7;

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
     * Terbitkan token Sanctum dengan masa berlaku TETAP menurut role (fixed expiry, bukan sliding).
     * Masa berlaku diatur di config/sanctum.php → `masa_token_hari` (admin 7 hari, peternak 30 hari).
     * Kedaluwarsa disimpan di kolom personal_access_tokens.expires_at; Sanctum menolak token yang lewat
     * batas itu (401) tanpa kode tambahan. Baris kedaluwarsa dibersihkan job terjadwal sanctum:prune-expired.
     *
     * @return array{token: string, expires_at: CarbonInterface}
     */
    public function buatToken(User $user): array
    {
        $hari = (int) config('sanctum.masa_token_hari.'.$user->role->value, self::MASA_TOKEN_CADANGAN_HARI);
        $kedaluwarsa = now()->addDays($hari);

        $token = $user->createToken('auth-token', ['*'], $kedaluwarsa);

        return [
            'token' => $token->plainTextToken,
            'expires_at' => $kedaluwarsa,
        ];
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
