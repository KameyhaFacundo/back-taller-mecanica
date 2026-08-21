<?php

namespace App\Http\Controllers;

use App\Models\Repuesto;
use App\Support\CurrentTaller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class RepuestoController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        // Sin with('proveedor') ni withCount('itemsOrden'): el front resuelve el
        // proveedor con su propia lista de opciones y el conteo no se usa en
        // la tabla. Quitar estos eager-loads alivia la consulta de opciones.
        $query = Repuesto::orderBy('nombre');

        if ($request->filled('q')) {
            $query->where('nombre', 'like', '%' . $request->string('q') . '%');
        }

        return response()->json($query->paginate($request->integer('per_page', 25)));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'proveedor_id' => ['nullable', Rule::exists('proveedores', 'id')->where('taller_id', app(CurrentTaller::class)->id())],
            'nombre' => ['required', 'string', 'max:255'],
            'stock_actual' => ['required', 'integer', 'min:0'],
            'stock_minimo' => ['required', 'integer', 'min:0'],
            'precio_costo' => ['nullable', 'numeric', 'min:0'],
            'precio_venta' => ['nullable', 'numeric', 'min:0'],
        ]);

        $repuesto = Repuesto::create($data);

        return response()->json($repuesto->load('proveedor'), 201);
    }

    public function show(Repuesto $repuesto): JsonResponse
    {
        return response()->json($repuesto->load('proveedor'));
    }

    public function update(Request $request, Repuesto $repuesto): JsonResponse
    {
        $data = $request->validate([
            'proveedor_id' => ['nullable', Rule::exists('proveedores', 'id')->where('taller_id', app(CurrentTaller::class)->id())],
            'nombre' => ['sometimes', 'string', 'max:255'],
            'stock_actual' => ['sometimes', 'integer', 'min:0'],
            'stock_minimo' => ['sometimes', 'integer', 'min:0'],
            'precio_costo' => ['nullable', 'numeric', 'min:0'],
            'precio_venta' => ['nullable', 'numeric', 'min:0'],
        ]);

        $repuesto->update($data);

        return response()->json($repuesto->load('proveedor'));
    }

    public function destroy(Request $request, Repuesto $repuesto): JsonResponse
    {
        $repuesto->delete();

        return response()->json(['message' => 'Repuesto eliminado.']);
    }

    public function import(Request $request): JsonResponse
    {
        $request->validate(['rows' => ['required', 'array']]);

        $creados = 0;
        $errores = [];

        DB::transaction(function () use ($request, &$creados, &$errores) {
            foreach ($request->input('rows') as $index => $row) {
                $validator = Validator::make($row, [
                    'proveedor_id' => ['nullable', Rule::exists('proveedores', 'id')->where('taller_id', app(CurrentTaller::class)->id())],
                    'nombre' => ['required', 'string', 'max:255'],
                    'stock_actual' => ['required', 'integer', 'min:0'],
                    'stock_minimo' => ['required', 'integer', 'min:0'],
                    'precio_costo' => ['nullable', 'numeric', 'min:0'],
                    'precio_venta' => ['nullable', 'numeric', 'min:0'],
                ]);

                if ($validator->fails()) {
                    $errores[] = 'Fila '.($index + 1).': '.$validator->errors()->first();
                    continue;
                }

                Repuesto::create($validator->validated());
                $creados++;
            }
        });

        return response()->json(['creados' => $creados, 'fallos' => count($errores), 'errores' => $errores]);
    }
}
