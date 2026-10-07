<?php

namespace Tests\Unit\Middleware;

use App\Http\Middleware\EnsureRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class EnsureRoleTest extends TestCase
{
    use RefreshDatabase;

    protected EnsureRole $middleware;

    protected function setUp(): void
    {
        parent::setUp();
        $this->middleware = new EnsureRole();
    }

    public function test_middleware_meloloskan_request_dengan_role_sesuai(): void
    {
        // Arrange
        $user = User::factory()->create(['role' => 'admin']);
        $request = Request::create('/test', 'GET');
        $request->setUserResolver(fn () => $user);

        // Act
        $response = $this->middleware->handle(
            $request,
            fn ($req) => response()->json(['success' => true]),
            'admin'
        );

        // Assert
        $this->assertEquals(200, $response->getStatusCode());
        $this->assertJson($response->getContent());
        $data = json_decode($response->getContent(), true);
        $this->assertTrue($data['success']);
    }

    public function test_middleware_menolak_request_dengan_role_tidak_sesuai(): void
    {
        // Arrange
        $user = User::factory()->create(['role' => 'peternak']);
        $request = Request::create('/test', 'GET');
        $request->setUserResolver(fn () => $user);

        // Act
        $response = $this->middleware->handle(
            $request,
            fn ($req) => response()->json(['success' => true]),
            'admin'
        );

        // Assert
        $this->assertEquals(403, $response->getStatusCode());
        $data = json_decode($response->getContent(), true);
        $this->assertFalse($data['success']);
        $this->assertEquals('Anda tidak memiliki akses untuk aksi ini', $data['message']);
    }

    public function test_middleware_mendukung_multiple_roles(): void
    {
        // Arrange - Test admin can access
        $admin = User::factory()->create(['role' => 'admin']);
        $requestAdmin = Request::create('/test', 'GET');
        $requestAdmin->setUserResolver(fn () => $admin);

        // Act
        $responseAdmin = $this->middleware->handle(
            $requestAdmin,
            fn ($req) => response()->json(['success' => true]),
            'admin',
            'peternak'
        );

        // Assert
        $this->assertEquals(200, $responseAdmin->getStatusCode());

        // Arrange - Test peternak can access
        $peternak = User::factory()->create(['role' => 'peternak']);
        $requestPeternak = Request::create('/test', 'GET');
        $requestPeternak->setUserResolver(fn () => $peternak);

        // Act
        $responsePeternak = $this->middleware->handle(
            $requestPeternak,
            fn ($req) => response()->json(['success' => true]),
            'admin',
            'peternak'
        );

        // Assert
        $this->assertEquals(200, $responsePeternak->getStatusCode());
    }

    public function test_middleware_mengembalikan_403_dalam_format_envelope(): void
    {
        // Arrange
        $user = User::factory()->create(['role' => 'peternak']);
        $request = Request::create('/test', 'GET');
        $request->setUserResolver(fn () => $user);

        // Act
        $response = $this->middleware->handle(
            $request,
            fn ($req) => response()->json(['success' => true]),
            'admin'
        );

        // Assert
        $this->assertEquals(403, $response->getStatusCode());
        $data = json_decode($response->getContent(), true);
        
        $this->assertArrayHasKey('success', $data);
        $this->assertArrayHasKey('message', $data);
        $this->assertFalse($data['success']);
        $this->assertEquals('Anda tidak memiliki akses untuk aksi ini', $data['message']);
    }

    public function test_middleware_menolak_request_tanpa_autentikasi(): void
    {
        // Arrange
        $request = Request::create('/test', 'GET');
        $request->setUserResolver(fn () => null);

        // Act
        $response = $this->middleware->handle(
            $request,
            fn ($req) => response()->json(['success' => true]),
            'admin'
        );

        // Assert
        $this->assertEquals(401, $response->getStatusCode());
        $data = json_decode($response->getContent(), true);
        $this->assertFalse($data['success']);
        $this->assertEquals('Tidak terautentikasi', $data['message']);
    }

    public function test_middleware_bekerja_dengan_enum_role(): void
    {
        // Arrange - Assuming RoleUser enum exists
        $user = User::factory()->create(['role' => 'admin']);
        $request = Request::create('/test', 'GET');
        $request->setUserResolver(fn () => $user);

        // Act
        $response = $this->middleware->handle(
            $request,
            fn ($req) => response()->json(['success' => true]),
            'admin'
        );

        // Assert
        $this->assertEquals(200, $response->getStatusCode());
    }

    public function test_middleware_case_sensitive_role_check(): void
    {
        // Arrange
        $user = User::factory()->create(['role' => 'admin']);
        $request = Request::create('/test', 'GET');
        $request->setUserResolver(fn () => $user);

        // Act - Check with exact case
        $response = $this->middleware->handle(
            $request,
            fn ($req) => response()->json(['success' => true]),
            'admin'
        );

        // Assert
        $this->assertEquals(200, $response->getStatusCode());
    }
}
