<?php

namespace App\Http\Controllers;

use App\Models\Configuracion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ConfiguracionController extends Controller
{
    public function show(): JsonResponse
    {
        return response()->json($this->configuracion());
    }

    public function update(Request $request): JsonResponse
    {
        $data = $request->validate([
            'nombre_negocio' => ['required', 'string', 'max:255'],
        ]);

        $configuracion = $this->configuracion();
        $configuracion->update($data);

        return response()->json($configuracion);
    }

    // Fila única: el negocio no necesita más de un registro de configuración.
    // Se crea con valores por defecto la primera vez que se pide. 'id' no es
    // fillable, así que el default va como $values (no como $attributes) para
    // que el create() lo aplique de verdad en vez de ignorarlo.
    private function configuracion(): Configuracion
    {
        return Configuracion::firstOrCreate([], ['nombre_negocio' => 'Mi taller']);
    }
}
