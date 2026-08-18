<?php

namespace Tests\Feature;

use App\Models\Cliente;
use App\Models\OrdenTrabajo;
use App\Models\User;
use App\Models\Vehiculo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class OrdenOwnershipSnapshotTest extends TestCase
{
    use RefreshDatabase;

    public function test_creating_an_order_snapshots_the_vehicles_current_owner(): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => 'admin']), ['*']);

        $original = Cliente::create(['nombre' => 'Claudio']);
        $original->telefonos()->create(['telefono' => '111']);
        $vehiculo = Vehiculo::create(['cliente_id' => $original->id, 'marca' => 'Fiat', 'modelo' => 'Cronos', 'patente' => 'AB123CD']);

        $response = $this->postJson('/api/ordenes', ['vehiculo_id' => $vehiculo->id]);

        $response->assertCreated();
        $this->assertSame($original->id, $response->json('cliente.id'));
    }

    public function test_reassigning_the_vehicle_does_not_rewrite_past_orders(): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => 'admin']), ['*']);

        $original = Cliente::create(['nombre' => 'Claudio']);
        $original->telefonos()->create(['telefono' => '111']);
        $nuevoDueno = Cliente::create(['nombre' => 'Martín']);
        $nuevoDueno->telefonos()->create(['telefono' => '222']);
        $vehiculo = Vehiculo::create(['cliente_id' => $original->id, 'marca' => 'Fiat', 'modelo' => 'Cronos', 'patente' => 'AB123CD']);

        $orden = OrdenTrabajo::create([
            'vehiculo_id' => $vehiculo->id,
            'cliente_id' => $vehiculo->cliente_id,
            'estado' => 'pendiente',
        ]);

        // The car is sold — reassign the vehicle to a different client.
        $vehiculo->update(['cliente_id' => $nuevoDueno->id]);

        $orden->refresh();
        $this->assertSame($original->id, $orden->cliente_id, 'Historical order must keep the original owner.');
        $this->assertSame($nuevoDueno->id, $vehiculo->fresh()->cliente_id, 'The vehicle itself should show the new owner.');
    }
}
