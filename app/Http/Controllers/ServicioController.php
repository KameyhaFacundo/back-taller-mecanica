<?php

namespace App\Http\Controllers;

use App\Models\Servicio;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class ServicioController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = Servicio::orderBy('nombre');

        if ($request->filled('q')) {
            $query->where('nombre', 'like', '%' . $request->string('q') . '%');
        }

        return response()->json($query->paginate($request->integer('per_page', 25)));
    }

    public function publicos(): JsonResponse
    {
        return response()->json(
            Servicio::where('autogestionable', true)
                ->orderBy('nombre')
                ->get(['id', 'nombre', 'duracion_min', 'precio_base'])
        );
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'nombre' => ['required', 'string', 'max:255'],
            'duracion_min' => ['required', 'integer', 'min:1'],
            'autogestionable' => ['sometimes', 'boolean'],
            'precio_base' => ['nullable', 'numeric', 'min:0'],
        ]);

        $servicio = Servicio::create($data);

        return response()->json($servicio, 201);
    }

    public function show(Servicio $servicio): JsonResponse
    {
        return response()->json($servicio);
    }

    public function update(Request $request, Servicio $servicio): JsonResponse
    {
        $data = $request->validate([
            'nombre' => ['sometimes', 'string', 'max:255'],
            'duracion_min' => ['sometimes', 'integer', 'min:1'],
            'autogestionable' => ['sometimes', 'boolean'],
            'precio_base' => ['nullable', 'numeric', 'min:0'],
        ]);

        $servicio->update($data);

        return response()->json($servicio);
    }

    public function destroy(Request $request, Servicio $servicio): JsonResponse
    {
        $servicio->delete();

        return response()->json(['message' => 'Servicio eliminado.']);
    }

    public function import(Request $request): JsonResponse
    {
        $request->validate(['rows' => ['required', 'array']]);

        $creados = 0;
        $errores = [];

        DB::transaction(function () use ($request, &$creados, &$errores) {
            foreach ($request->input('rows') as $index => $row) {
                $validator = Validator::make($row, [
                    'nombre' => ['required', 'string', 'max:255'],
                    'duracion_min' => ['required', 'integer', 'min:1'],
                    'autogestionable' => ['sometimes', 'boolean'],
                    'precio_base' => ['nullable', 'numeric', 'min:0'],
                ]);

                if ($validator->fails()) {
                    $errores[] = 'Fila '.($index + 1).': '.$validator->errors()->first();
                    continue;
                }

                Servicio::create($validator->validated());
                $creados++;
            }
        });

        return response()->json(['creados' => $creados, 'fallos' => count($errores), 'errores' => $errores]);
    }
}
