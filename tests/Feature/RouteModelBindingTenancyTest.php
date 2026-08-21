<?php

namespace Tests\Feature;

use App\Models\Servicio;
use App\Models\Taller;
use App\Models\User;
use App\Support\CurrentTaller;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class RouteModelBindingTenancyTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Regression test for a middleware-priority bug: Laravel's default
     * $middlewarePriority has no entry for the custom 'taller' middleware,
     * so SubstituteBindings (which resolves {servicio}/{turno}/etc. from the
     * route into an Eloquent model) ran before ResolveTaller ever set
     * CurrentTaller — every PUT/PATCH/DELETE with a route parameter threw
     * TenantContextMissingException in production, confirmed live on
     * /api/turnos/{turno}/estado and /api/servicios/{servicio}.
     *
     * Deliberately does NOT use actingAsTaller()/bindTaller(): those helpers
     * pre-seed CurrentTaller outside of any HTTP request, which would mask
     * the exact ordering bug this guards against. Auth and tenant
     * resolution here only happen through the real middleware pipeline, the
     * same way a live request works.
     */
    public function test_updating_a_resource_with_route_model_binding_resolves_the_tenant_first(): void
    {
        $taller = Taller::create(['nombre' => 'Taller de prueba', 'slug' => 'test-'.Str::random(10)]);

        // Setup only: bind the tenant just long enough for the creating()
        // hook to stamp taller_id, then clear it — the request below must
        // resolve the tenant on its own, through the real middleware
        // pipeline, exactly like a live request does.
        app(CurrentTaller::class)->set($taller);
        $servicio = Servicio::create(['nombre' => 'Cambio de aceite', 'duracion_min' => 30]);
        app(CurrentTaller::class)->clear();

        $user = User::factory()->create();
        $taller->usuarios()->attach($user->id, ['role' => 'admin']);
        Sanctum::actingAs($user, ['*']);

        $response = $this->putJson("/api/servicios/{$servicio->id}", [
            'nombre' => 'Cambio de aceite y filtro',
        ]);

        $response->assertOk();
        $this->assertSame('Cambio de aceite y filtro', $response->json('nombre'));
    }
}
