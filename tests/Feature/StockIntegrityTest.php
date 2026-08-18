<?php

namespace Tests\Feature;

use App\Models\Cliente;
use App\Models\OrdenTrabajo;
use App\Models\Repuesto;
use App\Models\User;
use App\Models\Vehiculo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class StockIntegrityTest extends TestCase
{
    use RefreshDatabase;

    public function test_creating_an_order_with_a_repuesto_item_decrements_stock(): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => 'admin']), ['*']);

        $cliente = Cliente::create(['nombre' => 'Claudio']);
        $cliente->telefonos()->create(['telefono' => '111']);
        $vehiculo = Vehiculo::create(['cliente_id' => $cliente->id, 'marca' => 'Fiat', 'modelo' => 'Cronos', 'patente' => 'AB123CD']);
        $repuesto = Repuesto::create(['nombre' => 'Filtro de aceite', 'stock_actual' => 10, 'stock_minimo' => 2]);

        $response = $this->postJson('/api/ordenes', [
            'vehiculo_id' => $vehiculo->id,
            'items' => [
                ['tipo' => 'repuesto', 'repuesto_id' => $repuesto->id, 'cantidad' => 3, 'precio' => 1000],
            ],
        ]);

        $response->assertCreated();
        $this->assertSame(7, $repuesto->fresh()->stock_actual);
    }

    public function test_deleting_an_order_restores_the_stock_it_consumed(): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => 'admin']), ['*']);

        $cliente = Cliente::create(['nombre' => 'Claudio']);
        $cliente->telefonos()->create(['telefono' => '111']);
        $vehiculo = Vehiculo::create(['cliente_id' => $cliente->id, 'marca' => 'Fiat', 'modelo' => 'Cronos', 'patente' => 'AB123CD']);
        $repuesto = Repuesto::create(['nombre' => 'Filtro de aceite', 'stock_actual' => 7, 'stock_minimo' => 2]);
        $orden = OrdenTrabajo::create(['vehiculo_id' => $vehiculo->id, 'cliente_id' => $cliente->id, 'estado' => 'pendiente']);
        $orden->items()->create(['tipo' => 'repuesto', 'repuesto_id' => $repuesto->id, 'cantidad' => 3, 'precio' => 1000]);

        $this->deleteJson("/api/ordenes/{$orden->id}")->assertOk();

        $this->assertNull(OrdenTrabajo::find($orden->id));
        $this->assertSame(10, $repuesto->fresh()->stock_actual, 'Deleting the order should restore the stock it consumed.');
    }
}
