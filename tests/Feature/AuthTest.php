<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_with_valid_credentials_returns_a_token(): void
    {
        // Hashed explicitly, matching how UserController actually creates
        // accounts — the model's 'hashed' cast is a backstop, not relied on.
        User::factory()->create(['email' => 'admin@taller.com', 'password' => Hash::make('secret123'), 'role' => 'admin']);

        $response = $this->postJson('/api/auth/login', ['email' => 'admin@taller.com', 'password' => 'secret123']);

        $response->assertOk();
        $this->assertNotEmpty($response->json('token.access_token'));
    }

    public function test_login_with_invalid_credentials_is_rejected(): void
    {
        User::factory()->create(['email' => 'admin@taller.com', 'password' => Hash::make('secret123')]);

        $response = $this->postJson('/api/auth/login', ['email' => 'admin@taller.com', 'password' => 'wrong']);

        $response->assertStatus(422);
    }

    public function test_protected_routes_reject_unauthenticated_requests(): void
    {
        $this->getJson('/api/clientes')->assertUnauthorized();
    }

    public function test_role_admin_middleware_blocks_non_admin_users(): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => 'empleado']), ['*']);

        $this->getJson('/api/users')->assertForbidden();
    }

    public function test_role_admin_middleware_allows_admin_users(): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => 'admin']), ['*']);

        $this->getJson('/api/users')->assertOk();
    }
}
