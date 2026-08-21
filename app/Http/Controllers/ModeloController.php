<?php

namespace App\Http\Controllers;

use App\Models\Modelo;
use App\Support\CurrentTaller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ModeloController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = Modelo::with('marca')->orderBy('nombre');

        if ($request->has('marca_id')) {
            $query->where('marca_id', $request->integer('marca_id'));
        }

        return response()->json($query->get());
    }

    public function publicos(Request $request): JsonResponse
    {
        $query = Modelo::with('marca')->orderBy('nombre');

        if ($request->has('marca_id')) {
            $query->where('marca_id', $request->integer('marca_id'));
        }

        return response()->json($query->get(['id', 'marca_id', 'nombre']));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'nombre' => ['required', 'string', 'max:100'],
            'marca_id' => ['sometimes', 'nullable', 'integer', Rule::exists('marcas', 'id')->where('taller_id', app(CurrentTaller::class)->id())],
        ]);

        $nombre = trim($data['nombre']);
        $marcaId = $data['marca_id'] ?? null;

        // Dedupe case-insensitive por (marca_id, nombre): "corolla" y "Corolla"
        // son el mismo modelo. Si llega sin marca_id, queda como modelo genérico.
        $existente = Modelo::where('marca_id', $marcaId)
            ->whereRaw('LOWER(nombre) = ?', [mb_strtolower($nombre)])
            ->first();
        if ($existente) {
            return response()->json($existente->load('marca'));
        }

        $modelo = Modelo::create([
            'marca_id' => $marcaId,
            'nombre' => mb_strtoupper(mb_substr($nombre, 0, 1)).mb_substr($nombre, 1),
        ]);

        return response()->json($modelo->load('marca'), 201);
    }

    public function destroy(Modelo $modelo): JsonResponse
    {
        $modelo->delete();

        return response()->json(['message' => 'Modelo eliminado.']);
    }
}