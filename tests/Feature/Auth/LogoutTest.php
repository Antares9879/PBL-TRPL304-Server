<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class LogoutTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_dapat_logout_dan_token_dicabut(): void
    {
        // Arrange
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        // Act
        $response = $this->postJson('/api/v1/auth/logout');

        // Assert
        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'data' => [
                    'message' => 'Logout berhasil',
                ],
            ]);

        // Verify token is revoked
        $this->assertDatabaseMissing('personal_access_tokens', [
            'tokenable_id' => $user->id,
            'tokenable_type' => get_class($user),
        ]);
    }

    public function test_logout_tanpa_token_mengembalikan_401(): void
    {
        // Act
        $response = $this->postJson('/api/v1/auth/logout');

        // Assert
        $response->assertStatus(401)
            ->assertJson([
                'success' => false,
                'message' => 'Tidak terautentikasi',
            ]);
    }

    public function test_logout_dicatat_di_audit_log(): void
    {
        // Arrange
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        // Act
        $this->postJson('/api/v1/auth/logout');

        // Assert
        $this->assertDatabaseHas('audit_log', [
            'action' => 'logout',
            'object_table' => 'users',
            'object_id' => $user->id,
            'result' => 'success',
        ]);
    }

    public function test_logout_dengan_token_tidak_valid_mengembalikan_401(): void
    {
        // Act
        $response = $this->withHeader('Authorization', 'Bearer invalid-token')
            ->postJson('/api/v1/auth/logout');

        // Assert
        $response->assertStatus(401);
    }
}
