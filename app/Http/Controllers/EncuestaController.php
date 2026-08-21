<?php

namespace App\Http\Controllers;

use App\Models\Encuesta;
use App\Support\CurrentTaller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class EncuestaController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = Encuesta::with('ordenTrabajo.vehiculo.cliente')->orderByDesc('fecha');

        if ($request->has('orden_id')) {
            $query->where('orden_id', $request->integer('orden_id'));
        }

        return response()->json($query->get());
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'orden_id' => ['required', Rule::exists('ordenes_trabajo', 'id')->where('taller_id', app(CurrentTaller::class)->id())],
            'puntaje' => ['required', 'integer', 'between:1,5'],
            'comentario' => ['nullable', 'string', 'max:1000'],
            'fecha' => ['required', 'date'],
        ]);

        $encuesta = Encuesta::create($data);

        return response()->json($encuesta->load('ordenTrabajo'), 201);
    }

    public function show(Encuesta $encuesta): JsonResponse
    {
        return response()->json($encuesta->load('ordenTrabajo'));
    }

    public function update(Request $request, Encuesta $encuesta): JsonResponse
    {
        $data = $request->validate([
            'puntaje' => ['sometimes', 'integer', 'between:1,5'],
            'comentario' => ['nullable', 'string', 'max:1000'],
            'fecha' => ['sometimes', 'date'],
        ]);

        $encuesta->update($data);

        return response()->json($encuesta->load('ordenTrabajo'));
    }

    public function destroy(Request $request, Encuesta $encuesta): JsonResponse
    {
        $encuesta->delete();

        return response()->json(['message' => 'Encuesta eliminada.']);
    }
}
