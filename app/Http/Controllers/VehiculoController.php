<?php

namespace App\Http\Controllers;

use App\Models\Vehiculo;
use App\Support\CurrentTaller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class VehiculoController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = Vehiculo::with(['cliente', 'clientes'])->orderBy('patente');

        if ($request->has('cliente_id')) {
            $query->whereHas('clientes', fn ($cq) => $cq->whereKey($request->integer('cliente_id')));
        }

        if ($request->filled('q')) {
            $q = $request->string('q');
            $query->where(fn ($qq) => $qq->where('patente', 'like', "%{$q}%")
                ->orWhere('marca', 'like', "%{$q}%")
                ->orWhere('modelo', 'like', "%{$q}%"));
        }

        return response()->json($query->paginate($request->integer('per_page', 25)));
    }

    public function store(Request $request): JsonResponse
    {
        $request->merge(['patente' => mb_strtoupper(trim((string) $request->input('patente', '')))]);

        $data = $request->validate([
            'cliente_id' => ['nullable', Rule::exists('clientes', 'id')->where('taller_id', app(CurrentTaller::class)->id())],
            'marca' => ['required', 'string', 'max:100'],
            'modelo' => ['required', 'string', 'max:100'],
            'anio' => ['nullable', 'integer', 'min:1900', 'max:2100'],
            'patente' => ['required', 'string', 'max:20', Rule::unique('vehiculos', 'patente')->where('taller_id', app(CurrentTaller::class)->id())],
            'kilometros' => ['nullable', 'integer', 'min:0'],
            'imagen_url' => ['nullable', 'url', 'max:500'],
        ]);

        $vehiculo = DB::transaction(function () use ($data) {
            $vehiculo = Vehiculo::create($data);

            if (! empty($data['cliente_id'])) {
                $vehiculo->clientes()->attach($data['cliente_id']);
            }

            return $vehiculo;
        });

        return response()->json($vehiculo->load(['cliente', 'clientes']), 201);
    }

    public function show(Vehiculo $vehiculo): JsonResponse
    {
        return response()->json($vehiculo->load(['cliente', 'clientes', 'turnos', 'ordenesTrabajo']));
    }

    public function update(Request $request, Vehiculo $vehiculo): JsonResponse
    {
        if ($request->has('patente')) {
            $request->merge(['patente' => mb_strtoupper(trim((string) $request->input('patente')))]);
        }

        $data = $request->validate([
            'cliente_id' => ['sometimes', Rule::exists('clientes', 'id')->where('taller_id', app(CurrentTaller::class)->id())],
            'marca' => ['sometimes', 'string', 'max:100'],
            'modelo' => ['sometimes', 'string', 'max:100'],
            'anio' => ['nullable', 'integer', 'min:1900', 'max:2100'],
            'patente' => ['sometimes', 'string', 'max:20', Rule::unique('vehiculos', 'patente')->where('taller_id', app(CurrentTaller::class)->id())->ignore($vehiculo->id)],
            'kilometros' => ['nullable', 'integer', 'min:0'],
            'imagen_url' => ['nullable', 'url', 'max:500'],
        ]);

        $vehiculo->update($data);

        if (! empty($data['cliente_id']) && ! $vehiculo->clientes()->whereKey($data['cliente_id'])->exists()) {
            $vehiculo->clientes()->attach($data['cliente_id']);
        }

        return response()->json($vehiculo->load(['cliente', 'clientes']));
    }

    public function destroy(Request $request, Vehiculo $vehiculo): JsonResponse
    {
        $vehiculo->delete();

        return response()->json(['message' => 'Vehículo eliminado.']);
    }

    /**
     * Bulk import. Rows must already carry a resolved cliente_id — the
     * frontend resolves "cliente" by name against its already-loaded list
     * before sending, so this stays a plain validate+create loop.
     */
    public function import(Request $request): JsonResponse
    {
        $request->validate(['rows' => ['required', 'array']]);

        $creados = 0;
        $errores = [];

        DB::transaction(function () use ($request, &$creados, &$errores) {
            foreach ($request->input('rows') as $index => $row) {
                $row['patente'] = mb_strtoupper(trim((string) ($row['patente'] ?? '')));
                $validator = Validator::make($row, [
                    'cliente_id' => ['nullable', Rule::exists('clientes', 'id')->where('taller_id', app(CurrentTaller::class)->id())],
                    'marca' => ['required', 'string', 'max:100'],
                    'modelo' => ['required', 'string', 'max:100'],
                    'anio' => ['nullable', 'integer', 'min:1900', 'max:2100'],
                    'patente' => ['required', 'string', 'max:20', Rule::unique('vehiculos', 'patente')->where('taller_id', app(CurrentTaller::class)->id())],
                    'kilometros' => ['nullable', 'integer', 'min:0'],
                    'imagen_url' => ['nullable', 'url', 'max:500'],
                ]);

                if ($validator->fails()) {
                    $errores[] = 'Fila '.($index + 1).': '.$validator->errors()->first();
                    continue;
                }

                $vehiculo = Vehiculo::create($validator->validated());
                if (! empty($validator->validated()['cliente_id'])) {
                    $vehiculo->clientes()->attach($validator->validated()['cliente_id']);
                }
                $creados++;
            }
        });

        return response()->json(['creados' => $creados, 'fallos' => count($errores), 'errores' => $errores]);
    }
}
