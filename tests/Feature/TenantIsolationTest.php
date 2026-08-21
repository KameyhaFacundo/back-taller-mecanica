<?php

namespace Tests\Feature;

use App\Models\Cliente;
use App\Models\Taller;
use App\Models\User;
use App\Support\CurrentTaller;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * The single most important correctness property of the whole system: one
 * taller must never be able to read, list, or write another taller's data.
 * Every prior tenancy bug this project hit (middleware priority, the pausado
 * cast) was about resolving the RIGHT taller — this test is about the scope
 * that keeps its data separate once resolved.
 */
class TenantIsolationTest extends TestCase
{
    use RefreshDatabase;

    private function crearClienteEnTaller(Taller $taller, string $nombre): Cliente
    {
        app(CurrentTaller::class)->set($taller);
        $cliente = Cliente::create(['nombre' => $nombre, 'telefono' => '3810000000']);
        app(CurrentTaller::class)->clear();

        return $cliente;
    }

    public function test_a_taller_cannot_fetch_another_tallers_cliente_by_id(): void
    {
        $tallerA = Taller::create(['nombre' => 'Taller A', 'slug' => 'taller-a']);
        $tallerB = Taller::create(['nombre' => 'Taller B', 'slug' => 'taller-b']);

        $clienteDeA = $this->crearClienteEnTaller($tallerA, 'Cliente secreto de A');

        $userB = User::factory()->create();
        $tallerB->usuarios()->attach($userB->id, ['role' => 'admin']);
        Sanctum::actingAs($userB, ['*']);

        $response = $this->getJson("/api/clientes/{$clienteDeA->id}", ['X-Taller-Id' => (string) $tallerB->id]);

        // 404, no 403: el registro no debe ni siquiera parecer que existe
        // para un taller ajeno — TallerScope lo filtra igual que si no
        // estuviera en la base.
        $response->assertStatus(404);
    }

    public function test_a_tallers_client_list_never_includes_another_tallers_clientes(): void
    {
        $tallerA = Taller::create(['nombre' => 'Taller A', 'slug' => 'taller-a-list']);
        $tallerB = Taller::create(['nombre' => 'Taller B', 'slug' => 'taller-b-list']);

        $this->crearClienteEnTaller($tallerA, 'Cliente de A');
        $this->crearClienteEnTaller($tallerB, 'Cliente de B');
        $this->crearClienteEnTaller($tallerB, 'Otro cliente de B');

        $userA = User::factory()->create();
        $tallerA->usuarios()->attach($userA->id, ['role' => 'admin']);
        Sanctum::actingAs($userA, ['*']);

        $response = $this->getJson('/api/clientes', ['X-Taller-Id' => (string) $tallerA->id]);

        $response->assertOk();
        $nombres = collect($response->json('data'))->pluck('nombre')->all();
        $this->assertSame(['Cliente de A'], $nombres);
    }

    public function test_a_taller_cannot_update_another_tallers_cliente(): void
    {
        $tallerA = Taller::create(['nombre' => 'Taller A', 'slug' => 'taller-a-upd']);
        $tallerB = Taller::create(['nombre' => 'Taller B', 'slug' => 'taller-b-upd']);

        $clienteDeA = $this->crearClienteEnTaller($tallerA, 'Cliente de A');

        $userB = User::factory()->create();
        $tallerB->usuarios()->attach($userB->id, ['role' => 'admin']);
        Sanctum::actingAs($userB, ['*']);

        $response = $this->putJson("/api/clientes/{$clienteDeA->id}", ['nombre' => 'Hackeado'], ['X-Taller-Id' => (string) $tallerB->id]);

        $response->assertStatus(404);
        $this->assertSame('Cliente de A', $clienteDeA->fresh()->nombre);
    }

    // Un usuario que pertenece a dos talleres solo debe ver los datos del
    // que eligió activar (header X-Taller-Id), nunca los de ambos mezclados.
    public function test_a_user_belonging_to_two_talleres_only_sees_the_active_ones_data(): void
    {
        $tallerA = Taller::create(['nombre' => 'Taller A', 'slug' => 'taller-a-multi']);
        $tallerB = Taller::create(['nombre' => 'Taller B', 'slug' => 'taller-b-multi']);

        $this->crearClienteEnTaller($tallerA, 'Cliente de A');
        $this->crearClienteEnTaller($tallerB, 'Cliente de B');

        $user = User::factory()->create();
        $tallerA->usuarios()->attach($user->id, ['role' => 'admin']);
        $tallerB->usuarios()->attach($user->id, ['role' => 'admin']);
        Sanctum::actingAs($user, ['*']);

        $comoA = $this->getJson('/api/clientes', ['X-Taller-Id' => (string) $tallerA->id]);
        $comoA->assertOk();
        $this->assertSame(['Cliente de A'], collect($comoA->json('data'))->pluck('nombre')->all());

        $comoB = $this->getJson('/api/clientes', ['X-Taller-Id' => (string) $tallerB->id]);
        $comoB->assertOk();
        $this->assertSame(['Cliente de B'], collect($comoB->json('data'))->pluck('nombre')->all());
    }
}
