<?php

namespace App\Http\Controllers;

use App\Models\OrdenTrabajo;
use App\Models\Presupuesto;
use App\Models\Repuesto;
use App\Models\Vehiculo;
use App\Support\CurrentTaller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PresupuestoController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = Presupuesto::with(['cliente', 'vehiculo.cliente', 'items.repuesto', 'orden'])
            ->orderByDesc('created_at');

        if ($request->filled('estado')) {
            $query->where('estado', $request->string('estado'));
        }

        if ($request->filled('q')) {
            $q = $request->string('q');
            $query->where(function ($qq) use ($q) {
                $qq->where('id', 'like', "%{$q}%")
                    ->orWhereHas('vehiculo', function ($vq) use ($q) {
                        $vq->where('patente', 'like', "%{$q}%")
                            ->orWhere('marca', 'like', "%{$q}%")
                            ->orWhere('modelo', 'like', "%{$q}%");
                    })
                    ->orWhereHas('cliente', fn ($cq) => $cq->where('nombre', 'like', "%{$q}%"))
                    ->orWhereHas('vehiculo.cliente', fn ($cq) => $cq->where('nombre', 'like', "%{$q}%"));
            });
        }

        return response()->json($query->paginate($request->integer('per_page', 25)));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validateData($request);

        $presupuesto = DB::transaction(function () use ($data) {
            $presupuesto = Presupuesto::create([
                'vehiculo_id' => $data['vehiculo_id'],
                'cliente_id' => $data['cliente_id'] ?? Vehiculo::findOrFail($data['vehiculo_id'])->cliente_id,
                'estado' => $data['estado'] ?? 'pendiente',
                'validez_dias' => $data['validez_dias'] ?? null,
                'notas' => $data['notas'] ?? null,
            ]);

            $this->syncItems($presupuesto, $data['items'] ?? []);

            return $presupuesto;
        });

        return response()->json($presupuesto->load(['vehiculo.cliente', 'cliente', 'items.repuesto', 'orden']), 201);
    }

    public function show(Presupuesto $presupuesto): JsonResponse
    {
        return response()->json($presupuesto->load(['vehiculo.cliente', 'cliente', 'items.repuesto', 'orden']));
    }

    public function update(Request $request, Presupuesto $presupuesto): JsonResponse
    {
        $data = $this->validateData($request, $presupuesto);

        DB::transaction(function () use ($presupuesto, $data) {
            $presupuesto->update([
                'vehiculo_id' => $data['vehiculo_id'] ?? $presupuesto->vehiculo_id,
                'cliente_id' => $data['cliente_id'] ?? $presupuesto->cliente_id,
                'estado' => $data['estado'] ?? $presupuesto->estado,
                'validez_dias' => array_key_exists('validez_dias', $data) ? $data['validez_dias'] : $presupuesto->validez_dias,
                'notas' => array_key_exists('notas', $data) ? $data['notas'] : $presupuesto->notas,
            ]);

            if (array_key_exists('items', $data)) {
                $this->syncItems($presupuesto, $data['items']);
            }
        });

        return response()->json($presupuesto->load(['vehiculo.cliente', 'cliente', 'items.repuesto', 'orden']));
    }

    public function destroy(Presupuesto $presupuesto): JsonResponse
    {
        if ($presupuesto->estado === 'convertido') {
            return response()->json([
                'message' => 'El presupuesto ya fue convertido en una orden de trabajo y no se puede eliminar.',
            ], 422);
        }

        $presupuesto->delete();

        return response()->json(['message' => 'Presupuesto eliminado.']);
    }

    public function convertir(Presupuesto $presupuesto): JsonResponse
    {
        if ($presupuesto->estado === 'convertido') {
            return response()->json(['message' => 'El presupuesto ya fue convertido en una orden de trabajo.'], 422);
        }

        if ($presupuesto->items->isEmpty()) {
            return response()->json(['message' => 'El presupuesto no tiene items para convertir.'], 422);
        }

        $orden = DB::transaction(function () use ($presupuesto) {
            // Igual que al guardar una orden: bloquea la fila del repuesto y
            // valida stock antes de descontar, para que dos conversiones
            // concurrentes no vendan de más (TOCTOU).
            foreach ($presupuesto->items as $item) {
                if ($item->tipo !== 'repuesto' || ! $item->repuesto_id) {
                    continue;
                }
                $repuesto = Repuesto::lockForUpdate()->find($item->repuesto_id);
                if ($repuesto && $repuesto->stock_actual < $item->cantidad) {
                    throw ValidationException::withMessages([
                        'items' => "Stock insuficiente de {$repuesto->nombre} (disponible: {$repuesto->stock_actual}).",
                    ]);
                }
                $repuesto?->decrement('stock_actual', $item->cantidad);
            }

            $orden = OrdenTrabajo::create([
                'vehiculo_id' => $presupuesto->vehiculo_id,
                'cliente_id' => $presupuesto->cliente_id,
                'estado' => 'pendiente',
            ]);

            foreach ($presupuesto->items as $item) {
                $orden->items()->create([
                    'repuesto_id' => $item->repuesto_id,
                    'tipo' => $item->tipo,
                    'cantidad' => $item->cantidad,
                    'precio' => $item->precio,
                    'descripcion' => $item->descripcion,
                ]);
            }

            $presupuesto->update([
                'estado' => 'convertido',
                'orden_id' => $orden->id,
            ]);

            return $orden;
        });

        return response()->json($orden->load(['vehiculo.cliente', 'cliente', 'items.repuesto', 'pagos']), 201);
    }

    private function validateData(Request $request, ?Presupuesto $presupuesto = null): array
    {
        $tallerId = app(CurrentTaller::class)->id();

        return $request->validate([
            'vehiculo_id' => ['required', Rule::exists('vehiculos', 'id')->where('taller_id', $tallerId)],
            'cliente_id' => ['nullable', Rule::exists('clientes', 'id')->where('taller_id', $tallerId)],
            'estado' => ['sometimes', Rule::in(['pendiente', 'aprobado', 'rechazado', 'convertido'])],
            'validez_dias' => ['nullable', 'integer', 'min:1', 'max:365'],
            'notas' => ['nullable', 'string', 'max:1000'],
            'items' => ['sometimes', 'array'],
            'items.*.id' => ['nullable', 'integer', Rule::exists('items_presupuesto', 'id')->where('taller_id', $tallerId)],
            'items.*.repuesto_id' => ['nullable', Rule::exists('repuestos', 'id')->where('taller_id', $tallerId)],
            'items.*.tipo' => ['required', Rule::in(['repuesto', 'mano_obra'])],
            'items.*.cantidad' => ['required', 'integer', 'min:1'],
            'items.*.precio' => ['required', 'numeric', 'min:0'],
            'items.*.descripcion' => ['nullable', 'string', 'max:255'],
        ]);
    }

    private function syncItems(Presupuesto $presupuesto, array $items): void
    {
        $keepIds = array_values(array_filter(array_column($items, 'id')));
        $presupuesto->items()->whereNotIn('id', $keepIds)->delete();

        foreach ($items as $itemData) {
            $attrs = [
                'repuesto_id' => $itemData['repuesto_id'] ?? null,
                'tipo' => $itemData['tipo'],
                'cantidad' => $itemData['cantidad'],
                'precio' => $itemData['precio'],
                'descripcion' => $itemData['descripcion'] ?? null,
            ];

            $item = ! empty($itemData['id']) ? $presupuesto->items()->find($itemData['id']) : null;
            if ($item) {
                $item->update($attrs);
            } else {
                $item = $presupuesto->items()->create($attrs);
            }
        }
    }
}