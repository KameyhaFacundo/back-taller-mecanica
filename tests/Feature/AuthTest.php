<?php

namespace Tests\Feature;

use App\Models\Taller;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_with_valid_credentials_returns_a_token(): void
    {
        // Hashed explicitly, matching how UserController actually creates
        // accounts — the model's 'hashed' cast is a backstop, not relied on.
        // Login requires an active taller membership; users without one cannot
        // access the panel.
        $taller = Taller::create(['nombre' => 'Taller de prueba', 'slug' => 'test-login']);
        $user = User::factory()->create(['email' => 'admin@taller.com', 'password' => Hash::make('secret123')]);
        $taller->usuarios()->attach($user->id, ['role' => 'admin']);

        $response = $this->postJson('/api/auth/login', ['email' => 'admin@taller.com', 'password' => 'secret123']);

        $response->assertOk();
        $this->assertNotEmpty($response->json('token.access_token'));
    }

    public function test_login_is_rejected_when_taller_is_paused(): void
    {
        $taller = Taller::create(['nombre' => 'Taller de prueba', 'slug' => 'test-pausado', 'activo' => false]);
        $user = User::factory()->create(['email' => 'admin@taller.com', 'password' => Hash::make('secret123')]);
        $taller->usuarios()->attach($user->id, ['role' => 'admin']);

        $response = $this->postJson('/api/auth/login', ['email' => 'admin@taller.com', 'password' => 'secret123']);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['email']);
    }

    public function test_login_with_invalid_credentials_is_rejected(): void
    {
        $taller = Taller::create(['nombre' => 'Taller de prueba', 'slug' => 'test-invalid']);
        $user = User::factory()->create(['email' => 'admin@taller.com', 'password' => Hash::make('secret123')]);
        $taller->usuarios()->attach($user->id, ['role' => 'admin']);

        $response = $this->postJson('/api/auth/login', ['email' => 'admin@taller.com', 'password' => 'wrong']);

        $response->assertStatus(422);
    }

    public function test_protected_routes_reject_unauthenticated_requests(): void
    {
        $this->getJson('/api/clientes')->assertUnauthorized();
    }

    public function test_role_admin_middleware_blocks_non_admin_users(): void
    {
        $this->actingAsTaller([], 'empleado');

        $this->getJson('/api/users')->assertForbidden();
    }

    public function test_role_admin_middleware_allows_admin_users(): void
    {
        $this->actingAsTaller([], 'admin');

        $this->getJson('/api/users')->assertOk();
    }

    public function test_update_password_requires_the_current_password(): void
    {
        $user = $this->actingAsTaller(['password' => Hash::make('secret123')]);

        $response = $this->putJson('/api/auth/password', [
            'current_password' => 'wrong',
            'password' => 'nuevaClave',
            'password_confirmation' => 'nuevaClave',
        ]);

        $response->assertStatus(422);
        $this->assertTrue(Hash::check('secret123', $user->fresh()->password));
    }

    public function test_update_password_changes_it_when_current_password_matches(): void
    {
        $user = $this->actingAsTaller(['password' => Hash::make('secret123')]);

        $response = $this->putJson('/api/auth/password', [
            'current_password' => 'secret123',
            'password' => 'nuevaClave',
            'password_confirmation' => 'nuevaClave',
        ]);

        $response->assertOk();
        $this->assertTrue(Hash::check('nuevaClave', $user->fresh()->password));
    }
}
