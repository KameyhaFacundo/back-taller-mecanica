<?php

namespace Tests\Feature;

use App\Models\Cliente;
use App\Models\OrdenTrabajo;
use App\Models\Vehiculo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SoftDeleteSafetyTest extends TestCase
{
    use RefreshDatabase;

    public function test_deleting_a_cliente_preserves_their_vehicles_and_orders(): void
    {
        $this->bindTaller();
        $cliente = Cliente::create(['nombre' => 'Claudio']);
        $cliente->telefonos()->create(['telefono' => '111']);
        $vehiculo = Vehiculo::create(['cliente_id' => $cliente->id, 'marca' => 'Fiat', 'modelo' => 'Cronos', 'patente' => 'AB123CD']);
        $orden = OrdenTrabajo::create(['vehiculo_id' => $vehiculo->id, 'cliente_id' => $cliente->id, 'estado' => 'pendiente']);

        $cliente->delete();

        $this->assertNull(Cliente::find($cliente->id), 'Soft-deleted cliente should not appear in normal queries.');
        $this->assertNotNull(Cliente::withTrashed()->find($cliente->id), 'Cliente row must still exist in the database.');
        $this->assertNotNull(Vehiculo::find($vehiculo->id), 'Vehiculo must survive the cliente soft-delete.');
        $this->assertNotNull(OrdenTrabajo::find($orden->id), 'Orden must survive the cliente soft-delete.');
    }
}
