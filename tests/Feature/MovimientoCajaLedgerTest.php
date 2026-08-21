<?php

namespace Tests\Feature;

use App\Models\Compra;
use App\Models\MovimientoCaja;
use App\Models\Proveedor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MovimientoCajaLedgerTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_paid_compra_mirrors_into_an_egreso_movimiento(): void
    {
        $this->bindTaller();
        $proveedor = Proveedor::create(['nombre' => 'Repuestos SA']);

        $compra = Compra::create([
            'proveedor_id' => $proveedor->id,
            'fecha' => now(),
            'importe' => 5000,
            'estado_pago' => 'pagado',
        ]);

        $movimiento = MovimientoCaja::where('compra_id', $compra->id)->first();
        $this->assertNotNull($movimiento);
        $this->assertSame('egreso', $movimiento->tipo);
        $this->assertEquals(5000, $movimiento->monto);
    }

    public function test_marking_a_compra_pendiente_removes_the_mirrored_movimiento(): void
    {
        $this->bindTaller();
        $proveedor = Proveedor::create(['nombre' => 'Repuestos SA']);
        $compra = Compra::create(['proveedor_id' => $proveedor->id, 'fecha' => now(), 'importe' => 5000, 'estado_pago' => 'pagado']);

        $compra->update(['estado_pago' => 'pendiente']);

        $this->assertNull(MovimientoCaja::where('compra_id', $compra->id)->first());
    }

    public function test_deleting_a_compra_removes_its_mirrored_movimiento(): void
    {
        $this->bindTaller();
        $proveedor = Proveedor::create(['nombre' => 'Repuestos SA']);
        $compra = Compra::create(['proveedor_id' => $proveedor->id, 'fecha' => now(), 'importe' => 5000, 'estado_pago' => 'pagado']);

        $compra->delete();

        $this->assertNull(MovimientoCaja::where('compra_id', $compra->id)->first());
    }
}
