<?php

namespace Tests\Feature;

use App\Models\Taller;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TallerPausadoAccesoTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Regression test: login already blocked a paused taller, but a token
     * issued before the pause kept working forever — ResolveTaller never
     * checked `activo`, so pausing a taller from Superadmin didn't cut off
     * staff who already had a session open. ResolveTallerPublico had this
     * check (the public booking page correctly went dark); the panel-side
     * middleware was missing the equivalent guard.
     */
    public function test_a_request_with_a_valid_token_is_blocked_once_its_taller_is_paused(): void
    {
        $taller = Taller::create(['nombre' => 'Taller de prueba', 'slug' => 'test-pausado-mid-session']);
        $user = User::factory()->create();
        $taller->usuarios()->attach($user->id, ['role' => 'admin']);
        Sanctum::actingAs($user, ['*']);

        // Works normally while the taller is active.
        $this->getJson('/api/servicios')->assertOk();

        $taller->update(['activo' => false]);

        // Re-bind with a fresh model: reusing the same $user instance would
        // serve ->talleres from Eloquent's relation cache (loaded by the
        // request above) instead of re-querying, masking the very check
        // this test exists to catch. A real second request never has this
        // problem — each one boots the app fresh and queries anew.
        Sanctum::actingAs($user->fresh(), ['*']);

        $response = $this->getJson('/api/servicios');

        $response->assertStatus(403);
        $this->assertStringContainsString('pausado', $response->json('message'));
    }

    /**
     * Regression test: Taller::$activo must be cast to a real boolean.
     * A prior version declared the cast via a `casts()` method, which is
     * Laravel 11 syntax — silently ignored on this app's Laravel 10, so
     * `activo` traveled as raw int (0/1) in JSON. Strict frontend checks
     * like `taller.activo !== false` treat `0` as truthy, so a paused
     * taller kept showing as "Activo" in the Superadmin panel.
     */
    public function test_taller_activo_is_serialized_as_a_real_boolean(): void
    {
        $taller = Taller::create(['nombre' => 'Taller de prueba', 'slug' => 'test-cast-bool', 'activo' => false]);

        $this->assertIsBool($taller->fresh()->activo);
        $this->assertSame(false, $taller->fresh()->toArray()['activo']);
    }
}
