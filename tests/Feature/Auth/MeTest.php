<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MeTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_dapat_mengakses_data_diri(): void
    {
        // Arrange
        $user = User::factory()->create([
            'nama' => 'Test User',
            'email' => 'test@example.com',
            'role' => 'admin',
            'kandang_tugas' => 'Kandang A',
        ]);
        Sanctum::actingAs($user);

        // Act
        $response = $this->getJson('/api/v1/auth/me');

        // Assert
        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'data' => [
                    'id' => $user->id,
                    'nama' => 'Test User',
                    'email' => 'test@example.com',
                    'role' => 'admin',
                    'kandang_tugas' => 'Kandang A',
                ],
            ]);
    }

    public function test_request_tanpa_token_mengembalikan_401(): void
    {
        // Act
        $response = $this->getJson('/api/v1/auth/me');

        // Assert
        $response->assertStatus(401)
            ->assertJson([
                'success' => false,
                'message' => 'Tidak terautentikasi',
            ]);
    }

    public function test_response_tidak_menampilkan_password(): void
    {
        // Arrange
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        // Act
        $response = $this->getJson('/api/v1/auth/me');

        // Assert
        $response->assertStatus(200);
        $data = $response->json('data');

        $this->assertArrayNotHasKey('password', $data);
        $this->assertArrayHasKey('id', $data);
        $this->assertArrayHasKey('nama', $data);
        $this->assertArrayHasKey('email', $data);
        $this->assertArrayHasKey('role', $data);
    }

    public function test_endpoint_me_mengembalikan_data_user_yang_terautentikasi(): void
    {
        // Arrange
        $user1 = User::factory()->create(['nama' => 'User 1']);
        $user2 = User::factory()->create(['nama' => 'User 2']);
        
        Sanctum::actingAs($user1);

        // Act
        $response = $this->getJson('/api/v1/auth/me');

        // Assert
        $response->assertStatus(200)
            ->assertJsonPath('data.nama', 'User 1')
            ->assertJsonMissing(['nama' => 'User 2']);
    }
}
