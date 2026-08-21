<?php

namespace App\Http\Controllers;

use App\Models\ItemOrden;
use App\Models\OrdenTrabajo;
use App\Models\Repuesto;
use App\Models\Vehiculo;
use App\Support\CurrentTaller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class OrdenTrabajoController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        // Lista liviana: el tablero solo necesita datos de cabecera y la lista de
        // servicios (mano de obra) de cada orden. Los items completos con su
        // repuesto y los pagos se cargan bajo demanda vía show() cuando se abre
        // el detalle, el formulario de edición o el cobro.
        $query = OrdenTrabajo::with(['cliente', 'asignado', 'items.repuesto', 'pagos'])
            ->orderByDesc('created_at');

        if ($request->has('estado')) {
            $query->where('estado', $request->input('estado'));
        }

        if ($request->has('vehiculo_id')) {
            $query->where('vehiculo_id', $request->integer('vehiculo_id'));
        }

        if ($request->filled('fecha_desde')) {
            $query->whereDate('created_at', '>=', $request->string('fecha_desde'));
        }

        if ($request->filled('fecha_hasta')) {
            $query->whereDate('created_at', '<=', $request->string('fecha_hasta'));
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

        $orden = DB::transaction(function () use ($data) {
            $orden = OrdenTrabajo::create([
                'turno_id' => $data['turno_id'] ?? null,
                'vehiculo_id' => $data['vehiculo_id'],
                'cliente_id' => $data['cliente_id'] ?? Vehiculo::findOrFail($data['vehiculo_id'])->cliente_id,
                'asignado_a' => $data['asignado_a'] ?? null,
                'estado' => $data['estado'] ?? 'pendiente',
                'fecha_inicio' => $data['fecha_inicio'] ?? null,
                'fecha_fin' => $data['fecha_fin'] ?? null,
            ]);

            $this->syncItems($orden, $data['items'] ?? []);

            return $orden;
        });

        return response()->json($orden->load(['vehiculo.cliente', 'cliente', 'asignado', 'turno', 'items.repuesto', 'pagos']), 201);
    }

    public function show(OrdenTrabajo $orden): JsonResponse
    {
        return response()->json($orden->load(['vehiculo.cliente', 'cliente', 'asignado', 'turno', 'items.repuesto', 'pagos', 'encuesta']));
    }

    public function update(Request $request, OrdenTrabajo $orden): JsonResponse
    {
        $data = $this->validateData($request, $orden);

        DB::transaction(function () use ($orden, $data) {
            $orden->update([
                'turno_id' => $data['turno_id'] ?? $orden->turno_id,
                'vehiculo_id' => $data['vehiculo_id'] ?? $orden->vehiculo_id,
                'cliente_id' => $data['cliente_id'] ?? $orden->cliente_id,
                'asignado_a' => array_key_exists('asignado_a', $data) ? $data['asignado_a'] : $orden->asignado_a,
                'estado' => $data['estado'] ?? $orden->estado,
                'fecha_inicio' => $data['fecha_inicio'] ?? $orden->fecha_inicio,
                'fecha_fin' => $data['fecha_fin'] ?? $orden->fecha_fin,
            ]);

            if (array_key_exists('items', $data)) {
                $this->syncItems($orden, $data['items']);
            }
        });

        return response()->json($orden->load(['vehiculo.cliente', 'cliente', 'asignado', 'turno', 'items.repuesto', 'pagos']));
    }

    public function cambiarEstado(Request $request, OrdenTrabajo $orden): JsonResponse
    {
        $data = $request->validate([
            'estado' => ['required', Rule::in(['pendiente', 'en_ejecucion', 'terminado', 'entregado'])],
        ]);

        $update = ['estado' => $data['estado']];

        if ($data['estado'] === 'en_ejecucion' && $orden->fecha_inicio === null) {
            $update['fecha_inicio'] = now();
        }

        if (in_array($data['estado'], ['terminado', 'entregado']) && $orden->fecha_fin === null) {
            $update['fecha_fin'] = now();
        }

        if ($data['estado'] === 'pendiente') {
            $update['fecha_inicio'] = null;
            $update['fecha_fin'] = null;
        }

        $orden->update($update);

        return response()->json($orden->load(['vehiculo.cliente', 'cliente', 'asignado', 'turno', 'items.repuesto', 'pagos']));
    }

    /**
     * Toggle a single item's checklist state. Kept separate from update()'s
     * syncItems() (which deletes and recreates every item on each save) so
     * checking off progress on a vehicle with several services doesn't
     * require re-sending the whole items array.
     */
    public function marcarItem(Request $request, OrdenTrabajo $orden, ItemOrden $item): JsonResponse
    {
        if ($item->orden_id !== $orden->id) {
            abort(404);
        }

        $data = $request->validate([
            'completado' => ['required', 'boolean'],
        ]);

        $item->update(['completado' => $data['completado']]);

        return response()->json($orden->load(['vehiculo.cliente', 'cliente', 'asignado', 'turno', 'items.repuesto', 'pagos']));
    }

    public function destroy(Request $request, OrdenTrabajo $orden): JsonResponse
    {
        if ($orden->pagos()->count() > 0) {
            return response()->json([
                'message' => 'La orden tiene cobros registrados. Eliminá primero esos movimientos en Caja.',
            ], 422);
        }

        DB::transaction(function () use ($orden) {
            $this->restoreStock($orden);
            $orden->delete();
        });

        return response()->json(['message' => 'Orden eliminada.']);
    }

    private function validateData(Request $request, ?OrdenTrabajo $orden = null): array
    {
        $tallerId = app(CurrentTaller::class)->id();

        return $request->validate([
            'turno_id' => ['nullable', Rule::exists('turnos', 'id')->where('taller_id', $tallerId)],
            'vehiculo_id' => ['required', Rule::exists('vehiculos', 'id')->where('taller_id', $tallerId)],
            'cliente_id' => ['nullable', Rule::exists('clientes', 'id')->where('taller_id', $tallerId)],
            'asignado_a' => ['nullable', Rule::exists('taller_user', 'user_id')->where('taller_id', $tallerId)],
            'estado' => ['sometimes', Rule::in(['pendiente', 'en_ejecucion', 'terminado', 'entregado'])],
            'fecha_inicio' => ['nullable', 'date'],
            'fecha_fin' => ['nullable', 'date', 'after_or_equal:fecha_inicio'],
            'items' => ['sometimes', 'array'],
            'items.*.id' => ['nullable', 'integer', Rule::exists('items_orden', 'id')->where('taller_id', $tallerId)],
            'items.*.repuesto_id' => ['nullable', Rule::exists('repuestos', 'id')->where('taller_id', $tallerId)],
            'items.*.tipo' => ['required', Rule::in(['repuesto', 'mano_obra'])],
            'items.*.cantidad' => ['required', 'integer', 'min:1'],
            'items.*.precio' => ['required', 'numeric', 'min:0'],
            'items.*.descripcion' => ['nullable', 'string', 'max:255'],
        ]);
    }

    /**
     * Update-or-create by id (instead of delete-all-and-recreate) so an
     * unrelated edit (e.g. reassigning a technician) doesn't wipe the
     * completado checklist state of items that didn't actually change.
     */
    private function syncItems(OrdenTrabajo $orden, array $items): void
    {
        $this->restoreStock($orden);

        $keepIds = array_values(array_filter(array_column($items, 'id')));
        $orden->items()->whereNotIn('id', $keepIds)->delete();

        foreach ($items as $itemData) {
            $attrs = [
                'repuesto_id' => $itemData['repuesto_id'] ?? null,
                'tipo' => $itemData['tipo'],
                'cantidad' => $itemData['cantidad'],
                'precio' => $itemData['precio'],
                'descripcion' => $itemData['descripcion'] ?? null,
            ];

            $item = ! empty($itemData['id']) ? $orden->items()->find($itemData['id']) : null;
            if ($item) {
                $item->update($attrs);
            } else {
                $item = $orden->items()->create($attrs);
            }

            if ($item->tipo === 'repuesto' && $item->repuesto_id) {
                // lockForUpdate: dentro de la transacción del caller, bloquea la
                // fila para que dos guardados concurrentes no pasen la misma
                // verificación de stock y terminen vendiendo de más (TOCTOU).
                $repuesto = Repuesto::lockForUpdate()->find($item->repuesto_id);
                if ($repuesto && $repuesto->stock_actual < $item->cantidad) {
                    throw ValidationException::withMessages([
                        'items' => "Stock insuficiente de {$repuesto->nombre} (disponible: {$repuesto->stock_actual}).",
                    ]);
                }
                $repuesto?->decrement('stock_actual', $item->cantidad);
            }
        }
    }

    private function restoreStock(OrdenTrabajo $orden): void
    {
        $orden->items()
            ->where('tipo', 'repuesto')
            ->whereNotNull('repuesto_id')
            ->get()
            ->each(function (ItemOrden $item) {
                // withTrashed: aunque el repuesto esté borrado, se restaura su
                // stock para que quede consistente si después se recupera.
                Repuesto::withTrashed()->find($item->repuesto_id)?->increment('stock_actual', $item->cantidad);
            });
    }
}
