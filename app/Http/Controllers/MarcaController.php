<?php

namespace App\Http\Controllers;

use App\Models\Marca;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MarcaController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json(Marca::orderBy('nombre')->get());
    }

    public function publicos(): JsonResponse
    {
        return response()->json(Marca::orderBy('nombre')->get(['id', 'nombre']));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'nombre' => ['required', 'string', 'max:100'],
        ]);

        $nombre = trim($data['nombre']);

        // Case-insensitive dedupe: "fiat", "FIAT" y "Fiat" son la misma marca.
        $existente = Marca::whereRaw('LOWER(nombre) = ?', [mb_strtolower($nombre)])->first();
        if ($existente) {
            return response()->json($existente);
        }

        $marca = Marca::create(['nombre' => mb_strtoupper(mb_substr($nombre, 0, 1)).mb_substr($nombre, 1)]);

        return response()->json($marca, 201);
    }

    public function destroy(Marca $marca): JsonResponse
    {
        $marca->delete();

        return response()->json(['message' => 'Marca eliminada.']);
    }
}