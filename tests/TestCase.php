<?php

namespace Tests;

use App\Models\Taller;
use App\Models\User;
use App\Support\CurrentTaller;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

abstract class TestCase extends BaseTestCase
{
    use CreatesApplication;

    /**
     * Binds a fresh taller as the active tenant, for tests that create
     * tenant-scoped models directly (not through an authenticated HTTP
     * request) — the global tenant scope throws without one bound.
     */
    protected function bindTaller(): Taller
    {
        $taller = Taller::create(['nombre' => 'Taller de prueba', 'slug' => 'test-'.Str::random(10)]);
        app(CurrentTaller::class)->set($taller);

        return $taller;
    }

    /**
     * Same as bindTaller(), but with the 'legacy' slug that
     * ResolveTallerPublico falls back to when a public/WhatsApp request
     * carries no ?taller= param — use this when the test also makes HTTP
     * calls to those routes, so the directly-created models and what the
     * request resolves to are the same tenant.
     */
    protected function bindLegacyTaller(): Taller
    {
        // The backfill_legacy_taller migration itself always seeds one
        // 'legacy' row on a fresh migrate (test DB included), so fetch it
        // instead of creating a second one and hitting the unique slug.
        $taller = Taller::firstOrCreate(['slug' => 'legacy'], ['nombre' => 'Taller de prueba']);
        app(CurrentTaller::class)->set($taller);

        return $taller;
    }

    /**
     * Creates a user with a single taller membership, binds that taller as
     * the active tenant (so direct model creation in the test works) and
     * authenticates the user via Sanctum (so HTTP requests work too — with
     * only one membership, ResolveTaller auto-selects it without needing an
     * X-Taller-Id header).
     */
    protected function actingAsTaller(array $userAttrs = [], string $role = 'admin'): User
    {
        $taller = $this->bindTaller();
        $user = User::factory()->create($userAttrs);
        $taller->usuarios()->attach($user->id, ['role' => $role]);

        Sanctum::actingAs($user, ['*']);

        return $user;
    }
}
