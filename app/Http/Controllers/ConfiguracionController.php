<?php

namespace App\Http\Controllers;

use App\Models\Configuracion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ConfiguracionController extends Controller
{
    public function show(): JsonResponse
    {
        return response()->json($this->configuracion());
    }

    public function update(Request $request): JsonResponse
    {
        $configuracion = $this->configuracion();

        $data = $request->validate([
            'nombre_negocio' => ['required', 'string', 'max:255'],
            'tipo_vehiculo' => ['nullable', 'string', 'max:100'],
            'direccion' => ['nullable', 'string', 'max:255'],
            'whatsapp' => ['nullable', 'string', 'max:50'],
            'horario' => ['nullable', 'string', 'max:255'],
            // Único a propósito a nivel global (no por taller): es el ID real
            // de Meta para un número de WhatsApp Business concreto — dos
            // talleres no pueden compartir el mismo número.
            'whatsapp_phone_number_id' => ['nullable', 'string', 'max:50', Rule::unique('configuraciones', 'whatsapp_phone_number_id')->ignore($configuracion->id)],
        ]);

        $configuracion->update($data);

        return response()->json($configuracion);
    }

    // Sin auth — la usa la landing pública de cada taller (/t/<slug>). Solo
    // expone los campos pensados para mostrarse afuera, nunca el modelo entero.
    public function publico(): JsonResponse
    {
        $configuracion = $this->configuracion();

        return response()->json(collect($configuracion)->only(['nombre_negocio', 'tipo_vehiculo', 'direccion', 'whatsapp', 'horario']));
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
