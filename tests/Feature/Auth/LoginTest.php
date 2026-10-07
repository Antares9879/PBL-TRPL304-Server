<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class LoginTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_dapat_login_dengan_kredensial_valid(): void
    {
        // Arrange
        $user = User::factory()->create([
            'email' => 'admin@test.com',
            'password' => Hash::make('password123'),
        ]);

        // Act
        $response = $this->postJson('/api/v1/auth/login', [
            'email' => 'admin@test.com',
            'password' => 'password123',
        ]);

        // Assert
        $response->assertStatus(200)
            ->assertJsonStructure([
                'success',
                'data' => [
                    'token',
                    'user' => [
                        'id',
                        'nama',
                        'email',
                        'role',
                        'kandang_tugas',
                    ],
                ],
            ])
            ->assertJson([
                'success' => true,
            ]);
    }

    public function test_login_gagal_dengan_kredensial_salah_mengembalikan_401(): void
    {
        // Arrange
        User::factory()->create([
            'email' => 'admin@test.com',
            'password' => Hash::make('password123'),
        ]);

        // Act
        $response = $this->postJson('/api/v1/auth/login', [
            'email' => 'admin@test.com',
            'password' => 'wrongpassword',
        ]);

        // Assert
        $response->assertStatus(401)
            ->assertJson([
                'success' => false,
                'message' => 'Kredensial tidak valid',
            ]);
    }

    public function test_login_mengembalikan_token_dan_data_user(): void
    {
        // Arrange
        $user = User::factory()->create([
            'nama' => 'Admin User',
            'email' => 'admin@test.com',
            'password' => Hash::make('password123'),
            'role' => 'admin',
        ]);

        // Act
        $response = $this->postJson('/api/v1/auth/login', [
            'email' => 'admin@test.com',
            'password' => 'password123',
        ]);

        // Assert
        $response->assertStatus(200)
            ->assertJsonPath('data.user.nama', 'Admin User')
            ->assertJsonPath('data.user.email', 'admin@test.com')
            ->assertJsonPath('data.user.role', 'admin');

        $this->assertNotEmpty($response->json('data.token'));
    }

    public function test_login_dicatat_di_audit_log(): void
    {
        // Arrange
        $user = User::factory()->create([
            'email' => 'admin@test.com',
            'password' => Hash::make('password123'),
        ]);

        // Act
        $this->postJson('/api/v1/auth/login', [
            'email' => 'admin@test.com',
            'password' => 'password123',
        ]);

        // Assert
        $this->assertDatabaseHas('audit_log', [
            'action' => 'login',
            'object_table' => 'users',
            'object_id' => $user->id,
            'result' => 'success',
        ]);
    }

    public function test_login_gagal_dicatat_di_audit_log(): void
    {
        // Arrange
        $user = User::factory()->create([
            'email' => 'admin@test.com',
            'password' => Hash::make('password123'),
        ]);

        // Act
        $this->postJson('/api/v1/auth/login', [
            'email' => 'admin@test.com',
            'password' => 'wrongpassword',
        ]);

        // Assert
        $this->assertDatabaseHas('audit_log', [
            'action' => 'login_failed',
            'object_table' => 'users',
            'object_id' => $user->id,
            'result' => 'failed',
        ]);
    }

    public function test_rate_limit_login_20_per_menit_per_ip(): void
    {
        // Arrange
        $user = User::factory()->create([
            'email' => 'admin@test.com',
            'password' => Hash::make('password123'),
        ]);

        // Act - Send 21 requests with different emails from same IP
        for ($i = 0; $i < 20; $i++) {
            $response = $this->postJson('/api/v1/auth/login', [
                'email' => "user{$i}@test.com",
                'password' => 'password123',
            ]);
            $response->assertStatus(401); // All should fail (user doesn't exist)
        }

        // The 21st request should be rate limited
        $response = $this->postJson('/api/v1/auth/login', [
            'email' => 'user21@test.com',
            'password' => 'password123',
        ]);

        // Assert
        $response->assertStatus(429)
            ->assertJson([
                'success' => false,
                'message' => 'Terlalu banyak percobaan, coba lagi nanti',
            ]);
    }

    public function test_rate_limit_login_5_per_menit_per_email_dan_ip(): void
    {
        // Arrange
        $user = User::factory()->create([
            'email' => 'admin@test.com',
            'password' => Hash::make('password123'),
        ]);

        // Act - Send 6 requests with same email from same IP
        for ($i = 0; $i < 5; $i++) {
            $response = $this->postJson('/api/v1/auth/login', [
                'email' => 'admin@test.com',
                'password' => 'wrongpassword',
            ]);
            $response->assertStatus(401);
        }

        // The 6th request should be rate limited
        $response = $this->postJson('/api/v1/auth/login', [
            'email' => 'admin@test.com',
            'password' => 'wrongpassword',
        ]);

        // Assert
        $response->assertStatus(429)
            ->assertJson([
                'success' => false,
                'message' => 'Terlalu banyak percobaan, coba lagi nanti',
            ]);
    }

    public function test_login_validasi_email_wajib_diisi(): void
    {
        // Act
        $response = $this->postJson('/api/v1/auth/login', [
            'password' => 'password123',
        ]);

        // Assert
        $response->assertStatus(422)
            ->assertJsonValidationErrors(['email']);
    }

    public function test_login_validasi_password_wajib_diisi(): void
    {
        // Act
        $response = $this->postJson('/api/v1/auth/login', [
            'email' => 'admin@test.com',
        ]);

        // Assert
        $response->assertStatus(422)
            ->assertJsonValidationErrors(['password']);
    }
}
