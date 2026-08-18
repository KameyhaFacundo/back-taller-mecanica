<?php

namespace Database\Seeders;

use App\Models\Cliente;
use App\Models\OrdenTrabajo;
use App\Models\Servicio;
use App\Models\Turno;
use App\Models\Vehiculo;
use Illuminate\Database\Seeder;

class DemoSeeder extends Seeder
{
    public function run(): void
    {
        $clientes = [
            ['nombre' => 'Claudio', 'telefono' => '+549110001', 'vehiculos' => [['marca' => 'Fiat', 'modelo' => 'Cronos', 'patente' => 'AB123CD'], ['marca' => 'Fiat', 'modelo' => 'Nuevo Palio', 'patente' => 'EF456GH']]],
            ['nombre' => 'Martín', 'telefono' => '+549110002', 'vehiculos' => [['marca' => 'Chevrolet', 'modelo' => 'Corsa', 'patente' => 'IJ789KL']]],
            ['nombre' => 'Andrea', 'telefono' => '+549110003', 'vehiculos' => [['marca' => 'Fiat', 'modelo' => 'Cronos', 'patente' => 'MN012OP']]],
            ['nombre' => 'Barbara V.', 'telefono' => '+549110004', 'vehiculos' => [['marca' => 'Fiat', 'modelo' => 'Cronos', 'patente' => 'QR345ST']]],
            ['nombre' => 'José V.', 'telefono' => '+549110005', 'vehiculos' => [['marca' => 'Fiat', 'modelo' => 'Cronos', 'patente' => 'UV678WX']]],
            ['nombre' => 'Sofía', 'telefono' => '+549110006', 'vehiculos' => [['marca' => 'Renault', 'modelo' => 'Clio', 'patente' => 'YZ901AB']]],
        ];

        $servicios = [
            ['nombre' => 'Cambio de aceite y filtros', 'duracion_min' => 60, 'autogestionable' => true],
            ['nombre' => 'Rotación de neumáticos', 'duracion_min' => 45, 'autogestionable' => true],
            ['nombre' => 'Alineación y balanceo', 'duracion_min' => 60, 'autogestionable' => true],
            ['nombre' => 'Pastillas de freno', 'duracion_min' => 90, 'autogestionable' => true],
            ['nombre' => 'Cambio de embrague', 'duracion_min' => 300, 'autogestionable' => false],
            ['nombre' => 'Reparación de motor', 'duracion_min' => 480, 'autogestionable' => false],
        ];

        $servicioModels = collect($servicios)->map(fn ($s) => Servicio::create($s));
        $cambioAceite = $servicioModels[0];
        $rotacion = $servicioModels[1];
        $embrague = $servicioModels[4];

        $hoy = now()->startOfDay();

        $turnoData = [
            [1, $cambioAceite->id, $hoy->copy()->setTime(9, 0), 'confirmado', 'auto'],
            [2, $rotacion->id, $hoy->copy()->setTime(10, 0), 'confirmado', 'auto'],
            [1, $cambioAceite->id, $hoy->copy()->setTime(11, 0), 'confirmado', 'auto'],
            [3, $embrague->id, $hoy->copy()->setTime(14, 0), 'confirmado', 'manual'],
        ];

        foreach ($clientes as $idx => $datosCliente) {
            $cliente = Cliente::create(['nombre' => $datosCliente['nombre']]);
            $cliente->telefonos()->create(['telefono' => $datosCliente['telefono']]);
            foreach ($datosCliente['vehiculos'] as $datosVehiculo) {
                $vehiculo = Vehiculo::create($datosVehiculo + ['cliente_id' => $cliente->id, 'kilometros' => 50000]);
                $turnosDeEsteCliente = array_filter($turnoData, fn ($t) => $t[0] === $idx + 1);
                foreach ($turnosDeEsteCliente as $t) {
                    Turno::create([
                        'vehiculo_id' => $vehiculo->id,
                        'servicio_id' => $t[1],
                        'fecha_hora' => $t[2],
                        'estado' => $t[3],
                        'origen' => $t[4],
                    ]);
                }
            }
        }

        $ordenData = [
            ['vehiculo_idx' => 1, 'estado' => 'en_ejecucion', 'cliente' => 'Claudio'],
            ['vehiculo_idx' => 2, 'estado' => 'en_ejecucion', 'cliente' => 'Martín'],
            ['vehiculo_idx' => 4, 'estado' => 'pendiente', 'cliente' => 'Barbara V.'],
            ['vehiculo_idx' => 5, 'estado' => 'pendiente', 'cliente' => 'José V.'],
            ['vehiculo_idx' => 6, 'estado' => 'terminado', 'cliente' => 'Sofía'],
        ];

        $todosLosVehiculos = Vehiculo::all();
        foreach ($ordenData as $o) {
            OrdenTrabajo::create([
                'vehiculo_id' => $todosLosVehiculos[$o['vehiculo_idx'] - 1]->id,
                'turno_id' => null,
                'estado' => $o['estado'],
            ]);
        }
    }
}
