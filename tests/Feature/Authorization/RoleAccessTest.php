<?php

namespace Tests\Feature\Authorization;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class RoleAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Setup test routes for role middleware testing
        Route::prefix('api/v1/test')->middleware('auth:sanctum')->group(function () {
            Route::get('/admin-only', function () {
                return response()->json(['message' => 'Admin access granted']);
            })->middleware('role:admin');

            Route::get('/peternak-only', function () {
                return response()->json(['message' => 'Peternak access granted']);
            })->middleware('role:peternak');

            Route::get('/both-roles', function () {
                return response()->json(['message' => 'Access granted']);
            })->middleware('role:admin,peternak');

            Route::get('/no-role-check', function () {
                return response()->json(['message' => 'Public authenticated access']);
            });
        });
    }

    public function test_admin_dapat_mengakses_endpoint_admin(): void
    {
        // Arrange
        $admin = User::factory()->create(['role' => 'admin']);
        Sanctum::actingAs($admin);

        // Act
        $response = $this->getJson('/api/v1/test/admin-only');

        // Assert
        $response->assertStatus(200)
            ->assertJson(['message' => 'Admin access granted']);
    }

    public function test_peternak_tidak_dapat_mengakses_endpoint_admin_mengembalikan_403(): void
    {
        // Arrange
        $peternak = User::factory()->create(['role' => 'peternak']);
        Sanctum::actingAs($peternak);

        // Act
        $response = $this->getJson('/api/v1/test/admin-only');

        // Assert
        $response->assertStatus(403)
            ->assertJson([
                'success' => false,
                'message' => 'Anda tidak memiliki akses untuk aksi ini',
            ]);
    }

    public function test_peternak_dapat_mengakses_endpoint_peternak(): void
    {
        // Arrange
        $peternak = User::factory()->create(['role' => 'peternak']);
        Sanctum::actingAs($peternak);

        // Act
        $response = $this->getJson('/api/v1/test/peternak-only');

        // Assert
        $response->assertStatus(200)
            ->assertJson(['message' => 'Peternak access granted']);
    }

    public function test_admin_tidak_dapat_mengakses_endpoint_peternak_mengembalikan_403(): void
    {
        // Arrange
        $admin = User::factory()->create(['role' => 'admin']);
        Sanctum::actingAs($admin);

        // Act
        $response = $this->getJson('/api/v1/test/peternak-only');

        // Assert
        $response->assertStatus(403)
            ->assertJson([
                'success' => false,
                'message' => 'Anda tidak memiliki akses untuk aksi ini',
            ]);
    }

    public function test_endpoint_tanpa_middleware_role_dapat_diakses_semua_role(): void
    {
        // Arrange - Test with admin
        $admin = User::factory()->create(['role' => 'admin']);
        Sanctum::actingAs($admin);

        // Act
        $responseAdmin = $this->getJson('/api/v1/test/no-role-check');

        // Assert
        $responseAdmin->assertStatus(200);

        // Arrange - Test with peternak
        $peternak = User::factory()->create(['role' => 'peternak']);
        Sanctum::actingAs($peternak);

        // Act
        $responsePeternak = $this->getJson('/api/v1/test/no-role-check');

        // Assert
        $responsePeternak->assertStatus(200);
    }

    public function test_middleware_role_mendukung_multiple_roles(): void
    {
        // Arrange - Test with admin
        $admin = User::factory()->create(['role' => 'admin']);
        Sanctum::actingAs($admin);

        // Act
        $responseAdmin = $this->getJson('/api/v1/test/both-roles');

        // Assert
        $responseAdmin->assertStatus(200)
            ->assertJson(['message' => 'Access granted']);

        // Arrange - Test with peternak
        $peternak = User::factory()->create(['role' => 'peternak']);
        Sanctum::actingAs($peternak);

        // Act
        $responsePeternak = $this->getJson('/api/v1/test/both-roles');

        // Assert
        $responsePeternak->assertStatus(200)
            ->assertJson(['message' => 'Access granted']);
    }

    public function test_unauthenticated_user_tidak_dapat_mengakses_endpoint_protected(): void
    {
        // Act
        $response = $this->getJson('/api/v1/test/admin-only');

        // Assert
        $response->assertStatus(401)
            ->assertJson([
                'success' => false,
                'message' => 'Tidak terautentikasi',
            ]);
    }
}
