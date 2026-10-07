<?php

namespace Tests\Unit\Services;

use App\Models\User;
use App\Services\AuthService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AuthServiceTest extends TestCase
{
    use RefreshDatabase;

    protected AuthService $authService;

    protected function setUp(): void
    {
        parent::setUp();
        $this->authService = new AuthService();
    }

    public function test_attempt_login_dengan_kredensial_valid_mengembalikan_user(): void
    {
        // Arrange
        $user = User::factory()->create([
            'email' => 'test@example.com',
            'password' => Hash::make('password123'),
        ]);

        // Act
        $result = $this->authService->attemptLogin('test@example.com', 'password123');

        // Assert
        $this->assertNotNull($result);
        $this->assertInstanceOf(User::class, $result);
        $this->assertEquals($user->id, $result->id);
        $this->assertEquals('test@example.com', $result->email);
    }

    public function test_attempt_login_dengan_kredensial_salah_mengembalikan_null(): void
    {
        // Arrange
        User::factory()->create([
            'email' => 'test@example.com',
            'password' => Hash::make('password123'),
        ]);

        // Act
        $result = $this->authService->attemptLogin('test@example.com', 'wrongpassword');

        // Assert
        $this->assertNull($result);
    }

    public function test_attempt_login_dengan_email_tidak_terdaftar_mengembalikan_null(): void
    {
        // Act
        $result = $this->authService->attemptLogin('nonexistent@example.com', 'password123');

        // Assert
        $this->assertNull($result);
    }

    public function test_attempt_login_sukses_mencatat_ke_audit_log(): void
    {
        // Arrange
        $user = User::factory()->create([
            'email' => 'test@example.com',
            'password' => Hash::make('password123'),
        ]);

        // Act
        $this->authService->attemptLogin('test@example.com', 'password123');

        // Assert
        $this->assertDatabaseHas('audit_log', [
            'action' => 'login',
            'object_table' => 'users',
            'object_id' => $user->id,
            'result' => 'success',
            'actor_user_id' => $user->id,
        ]);
    }

    public function test_attempt_login_gagal_mencatat_ke_audit_log(): void
    {
        // Arrange
        $user = User::factory()->create([
            'email' => 'test@example.com',
            'password' => Hash::make('password123'),
        ]);

        // Act
        $this->authService->attemptLogin('test@example.com', 'wrongpassword');

        // Assert
        $this->assertDatabaseHas('audit_log', [
            'action' => 'login_failed',
            'object_table' => 'users',
            'object_id' => $user->id,
            'result' => 'failed',
        ]);
    }

    public function test_revoke_token_menghapus_token_aktif(): void
    {
        // Arrange
        $user = User::factory()->create();
        $token = $user->createToken('test-token');
        
        // Verify token exists
        $this->assertDatabaseHas('personal_access_tokens', [
            'tokenable_id' => $user->id,
            'name' => 'test-token',
        ]);

        // Set the current access token
        $user->withAccessToken($token->accessToken);

        // Act
        $this->authService->revokeToken($user);

        // Assert
        $this->assertDatabaseMissing('personal_access_tokens', [
            'tokenable_id' => $user->id,
            'name' => 'test-token',
        ]);
    }

    public function test_revoke_token_mencatat_ke_audit_log(): void
    {
        // Arrange
        $user = User::factory()->create();
        $token = $user->createToken('test-token');
        
        // Set the current access token
        $user->withAccessToken($token->accessToken);

        // Act
        $this->authService->revokeToken($user);

        // Assert
        $this->assertDatabaseHas('audit_log', [
            'action' => 'logout',
            'object_table' => 'users',
            'object_id' => $user->id,
            'result' => 'success',
            'actor_user_id' => $user->id,
        ]);
    }
}
