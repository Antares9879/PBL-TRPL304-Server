<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Hash;

class AuthService
{
    /**
     * Attempt to authenticate a user with email and password.
     *
     * @param string $email
     * @param string $password
     * @return User|null
     */
    public function attemptLogin(string $email, string $password): ?User
    {
        // Find user by email
        $user = User::where('email', $email)->first();

        // Check if user exists and password is correct
        if (!$user || !Hash::check($password, $user->password)) {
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
     * @param User $user
     * @return void
     * @throws \RuntimeException if no active token found
     */
    public function revokeToken(User $user): void
    {
        $currentToken = $user->currentAccessToken();
        
        // Defensive check - should not be null in normal authenticated flow
        if (!$currentToken) {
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
