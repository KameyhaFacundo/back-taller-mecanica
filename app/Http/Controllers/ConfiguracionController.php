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
        $configuracion = $this->configuracion();

        return response()->json([...$configuracion->toArray(), 'horario' => $configuracion->horarioTexto()]);
    }

    public function update(Request $request): JsonResponse
    {
        $configuracion = $this->configuracion();

        $data = $request->validate([
            'nombre_negocio' => ['required', 'string', 'max:255'],
            'tipo_vehiculo' => ['nullable', 'string', 'max:100'],
            'direccion' => ['nullable', 'string', 'max:255'],
            'whatsapp' => ['nullable', 'string', 'max:50'],
            'dias_laborables' => ['required', 'array', 'min:1'],
            'dias_laborables.*' => ['integer', 'between:0,6'],
            'hora_apertura' => ['required', 'date_format:H:i'],
            'hora_cierre' => ['required', 'date_format:H:i', 'after:hora_apertura'],
            // Único a propósito a nivel global (no por taller): es el ID real
            // de Meta para un número de WhatsApp Business concreto — dos
            // talleres no pueden compartir el mismo número.
            'whatsapp_phone_number_id' => ['nullable', 'string', 'max:50', Rule::unique('configuraciones', 'whatsapp_phone_number_id')->ignore($configuracion->id)],
        ]);

        $configuracion->update($data);

        return response()->json([...$configuracion->toArray(), 'horario' => $configuracion->horarioTexto()]);
    }

    // Sin auth — la usa la landing pública de cada taller (/t/<slug>). Solo
    // expone los campos pensados para mostrarse afuera, nunca el modelo entero.
    public function publico(): JsonResponse
    {
        $configuracion = $this->configuracion();

        return response()->json([
            ...collect($configuracion)->only(['nombre_negocio', 'tipo_vehiculo', 'direccion', 'whatsapp'])->all(),
            'horario' => $configuracion->horarioTexto(),
        ]);
    }

    // Fila única: el negocio no necesita más de un registro de configuración.
    // Se crea con valores por defecto la primera vez que se pide. 'id' no es
    // fillable, así que el default va como $values (no como $attributes) para
    // que el create() lo aplique de verdad en vez de ignorarlo.
    private function configuracion(): Configuracion
    {
        return Configuracion::firstOrCreate([], [
            'nombre_negocio' => 'Mi taller',
            'dias_laborables' => [1, 2, 3, 4, 5],
            'hora_apertura' => '08:00',
            'hora_cierre' => '20:00',
        ]);
    }
}
