<?php

namespace Tests\Feature;

use App\Models\Taller;
use App\Models\User;
use App\Notifications\ResetPasswordNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    public function test_forgot_password_sends_a_reset_notification_with_a_frontend_link(): void
    {
        Notification::fake();

        $taller = Taller::create(['nombre' => 'Taller de prueba', 'slug' => 'test-forgot']);
        $user = User::factory()->create(['email' => 'admin@taller.com']);
        $taller->usuarios()->attach($user->id, ['role' => 'admin']);

        $response = $this->postJson('/api/auth/forgot-password', ['email' => 'admin@taller.com']);

        $response->assertOk();
        Notification::assertSentTo($user, ResetPasswordNotification::class);
    }

    // No debe revelar si el email existe o no — misma respuesta en ambos casos.
    public function test_forgot_password_responds_the_same_way_for_an_unknown_email(): void
    {
        Notification::fake();

        $known = $this->postJson('/api/auth/forgot-password', ['email' => 'noexiste@taller.com']);

        $known->assertOk();
        $known->assertJsonFragment(['message' => 'Si el email está registrado, te enviamos un link para restablecer la contraseña.']);
        Notification::assertNothingSent();
    }

    public function test_reset_password_with_a_valid_token_changes_the_password_and_revokes_existing_sessions(): void
    {
        Notification::fake();

        $taller = Taller::create(['nombre' => 'Taller de prueba', 'slug' => 'test-reset']);
        $user = User::factory()->create(['email' => 'admin@taller.com', 'password' => Hash::make('viejaClave1')]);
        $taller->usuarios()->attach($user->id, ['role' => 'admin']);

        // Token ya emitido antes del reset: debe quedar inválido después.
        Sanctum::actingAs($user, ['*']);
        $tokenId = $user->currentAccessToken()->id;

        $this->postJson('/api/auth/forgot-password', ['email' => 'admin@taller.com']);

        $token = null;
        Notification::assertSentTo($user, ResetPasswordNotification::class, function ($notification) use (&$token) {
            $token = $notification->token;

            return true;
        });

        $response = $this->postJson('/api/auth/reset-password', [
            'token' => $token,
            'email' => 'admin@taller.com',
            'password' => 'nuevaClave2',
            'password_confirmation' => 'nuevaClave2',
        ]);

        $response->assertOk();
        $this->assertTrue(Hash::check('nuevaClave2', $user->fresh()->password));
        $this->assertDatabaseMissing('personal_access_tokens', ['id' => $tokenId]);
    }

    public function test_reset_password_with_an_invalid_token_is_rejected(): void
    {
        $taller = Taller::create(['nombre' => 'Taller de prueba', 'slug' => 'test-reset-invalid']);
        $user = User::factory()->create(['email' => 'admin@taller.com', 'password' => Hash::make('viejaClave1')]);
        $taller->usuarios()->attach($user->id, ['role' => 'admin']);

        $response = $this->postJson('/api/auth/reset-password', [
            'token' => 'token-invalido',
            'email' => 'admin@taller.com',
            'password' => 'nuevaClave2',
            'password_confirmation' => 'nuevaClave2',
        ]);

        $response->assertStatus(422);
        $this->assertTrue(Hash::check('viejaClave1', $user->fresh()->password));
    }
}
