<?php

namespace App\Http\Controllers;

use App\Models\Compra;
use App\Models\Repuesto;
use App\Support\CurrentTaller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class CompraController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = Compra::with(['proveedor', 'items.repuesto'])->orderByDesc('fecha');

        if ($request->has('proveedor_id')) {
            $query->where('proveedor_id', $request->integer('proveedor_id'));
        }

        if ($request->has('estado_pago')) {
            $query->where('estado_pago', $request->input('estado_pago'));
        }

        if ($request->filled('q')) {
            $q = $request->string('q');
            $query->where(function ($qq) use ($q) {
                $qq->whereHas('proveedor', fn ($pq) => $pq->where('nombre', 'like', "%{$q}%"))
                    ->orWhereHas('items', function ($iq) use ($q) {
                        $iq->where('descripcion', 'like', "%{$q}%")
                            ->orWhereHas('repuesto', fn ($rq) => $rq->where('nombre', 'like', "%{$q}%"));
                    });
            });
        }

        return response()->json($query->paginate($request->integer('per_page', 25)));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validateData($request);

        $compra = DB::transaction(function () use ($data) {
            $importe = $this->calcularImporte($data['items'] ?? []);
            $compra = Compra::create([
                'proveedor_id' => $data['proveedor_id'],
                'fecha' => $data['fecha'],
                'importe' => $importe ?? $data['importe'] ?? 0,
                'estado_pago' => $data['estado_pago'] ?? 'pendiente',
            ]);

            $this->syncItems($compra, $data['items'] ?? []);

            return $compra;
        });

        return response()->json($compra->load(['proveedor', 'items.repuesto']), 201);
    }

    public function show(Compra $compra): JsonResponse
    {
        return response()->json($compra->load(['proveedor', 'items.repuesto']));
    }

    public function update(Request $request, Compra $compra): JsonResponse
    {
        $data = $this->validateData($request, $compra);

        DB::transaction(function () use ($compra, $data) {
            $importe = array_key_exists('items', $data) ? $this->calcularImporte($data['items'] ?? []) : null;

            $compra->update([
                'proveedor_id' => $data['proveedor_id'] ?? $compra->proveedor_id,
                'fecha' => $data['fecha'] ?? $compra->fecha,
                'importe' => $importe ?? $data['importe'] ?? $compra->importe,
                'estado_pago' => $data['estado_pago'] ?? $compra->estado_pago,
            ]);

            if (array_key_exists('items', $data)) {
                $this->syncItems($compra, $data['items'] ?? []);
            }
        });

        return response()->json($compra->load(['proveedor', 'items.repuesto']));
    }

    public function destroy(Request $request, Compra $compra): JsonResponse
    {
        DB::transaction(function () use ($compra) {
            $this->restoreStock($compra);
            $compra->delete();
        });

        return response()->json(['message' => 'Compra eliminada.']);
    }

    /**
     * Bulk import. Rows must already be grouped into compra-shaped objects
     * ({proveedor_id, fecha, estado_pago, items: [...]}) — the frontend
     * groups raw Excel rows by proveedor+fecha and resolves names to ids
     * against its already-loaded lists before sending.
     */
    public function import(Request $request): JsonResponse
    {
        $request->validate(['rows' => ['required', 'array']]);

        $creados = 0;
        $errores = [];

        DB::transaction(function () use ($request, &$creados, &$errores) {
            foreach ($request->input('rows') as $index => $row) {
                $validator = Validator::make($row, [
                    'proveedor_id' => ['required', Rule::exists('proveedores', 'id')->where('taller_id', app(CurrentTaller::class)->id())],
                    'fecha' => ['required', 'date'],
                    'estado_pago' => ['sometimes', Rule::in(['pendiente', 'pagado'])],
                    'items' => ['required', 'array', 'min:1'],
                    'items.*.repuesto_id' => ['nullable', Rule::exists('repuestos', 'id')->where('taller_id', app(CurrentTaller::class)->id())],
                    'items.*.descripcion' => ['nullable', 'string', 'max:255'],
                    'items.*.cantidad' => ['required', 'integer', 'min:1'],
                    'items.*.precio' => ['required', 'numeric', 'min:0'],
                ]);

                if ($validator->fails()) {
                    $errores[] = 'Fila '.($index + 1).': '.$validator->errors()->first();
                    continue;
                }

                $data = $validator->validated();
                $compra = Compra::create([
                    'proveedor_id' => $data['proveedor_id'],
                    'fecha' => $data['fecha'],
                    'importe' => $this->calcularImporte($data['items']) ?? 0,
                    'estado_pago' => $data['estado_pago'] ?? 'pendiente',
                ]);
                $this->syncItems($compra, $data['items']);
                $creados++;
            }
        });

        return response()->json(['creados' => $creados, 'fallos' => count($errores), 'errores' => $errores]);
    }

    private function validateData(Request $request, ?Compra $compra = null): array
    {
        return $request->validate([
            'proveedor_id' => ['required', Rule::exists('proveedores', 'id')->where('taller_id', app(CurrentTaller::class)->id())],
            'fecha' => ['required', 'date'],
            'importe' => ['sometimes', 'numeric', 'min:0'],
            'estado_pago' => ['sometimes', Rule::in(['pendiente', 'pagado'])],
            'items' => ['sometimes', 'array'],
            'items.*.repuesto_id' => ['nullable', Rule::exists('repuestos', 'id')->where('taller_id', app(CurrentTaller::class)->id())],
            'items.*.descripcion' => ['nullable', 'string', 'max:255'],
            'items.*.cantidad' => ['required', 'integer', 'min:1'],
            'items.*.precio' => ['required', 'numeric', 'min:0'],
        ]);
    }

    private function calcularImporte(array $items): ?float
    {
        if (empty($items)) {
            return null;
        }

        return (float) collect($items)->sum(fn ($item) => (float) $item['precio'] * (int) $item['cantidad']);
    }

    private function syncItems(Compra $compra, array $items): void
    {
        $this->restoreStock($compra);

        $compra->items()->delete();

        foreach ($items as $itemData) {
            $item = $compra->items()->create([
                'repuesto_id' => $itemData['repuesto_id'] ?? null,
                'descripcion' => $itemData['descripcion'] ?? null,
                'cantidad' => $itemData['cantidad'],
                'precio' => $itemData['precio'],
            ]);

            if ($item->repuesto_id) {
                Repuesto::find($item->repuesto_id)?->increment('stock_actual', $item->cantidad);
            }
        }
    }

    private function restoreStock(Compra $compra): void
    {
        $compra->items()
            ->whereNotNull('repuesto_id')
            ->get()
            ->each(function ($item) {
                Repuesto::find($item->repuesto_id)?->decrement('stock_actual', $item->cantidad);
            });
    }
}