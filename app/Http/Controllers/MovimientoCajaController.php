<?php

namespace App\Http\Controllers;

use App\Models\MovimientoCaja;
use App\Models\OrdenTrabajo;
use App\Support\CurrentTaller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class MovimientoCajaController extends Controller
{
    /**
     * Unified caja ledger. Pass ?tipo=ingreso or ?tipo=egreso to scope it
     * (the "Cobros" tab uses tipo=ingreso); with no filter this is the full
     * chronological ledger of everything in and out.
     */
    public function index(Request $request): JsonResponse
    {
        $query = MovimientoCaja::with(['ordenTrabajo.vehiculo.cliente', 'ordenTrabajo.cliente', 'proveedor', 'compra'])
            ->orderByDesc('fecha')
            ->orderByDesc('id');

        if ($request->has('tipo')) {
            $query->where('tipo', $request->input('tipo'));
        }

        if ($request->has('desde')) {
            $query->whereDate('fecha', '>=', $request->date('desde'));
        }

        if ($request->has('hasta')) {
            $query->whereDate('fecha', '<=', $request->date('hasta'));
        }

        if ($request->has('metodo')) {
            $query->where('metodo', $request->input('metodo'));
        }

        return response()->json($query->paginate($request->integer('per_page', 25)));
    }

    /**
     * Registers a customer payment (ingreso) against an order. Egresos are
     * never created here — they're mirrored automatically from Compra (see
     * Compra::booted()) so there's exactly one place that writes them.
     */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'orden_id' => ['required', Rule::exists('ordenes_trabajo', 'id')->where('taller_id', app(CurrentTaller::class)->id())],
            'monto' => ['required', 'numeric', 'min:0.01'],
            'metodo' => ['sometimes', Rule::in(['efectivo', 'transferencia', 'tarjeta', 'mercadopago', 'otro'])],
            'fecha' => ['sometimes', 'date'],
            'referencia' => ['nullable', 'string', 'max:255'],
        ]);

        // Payments recorded "now" by default; an optional fecha lets the
        // workshop backdate a cobro (e.g. money received the day before).
        $data['fecha'] ??= now();

        $orden = OrdenTrabajo::with('pagos')->find($data['orden_id']);
        $total = (float) $orden->total;
        $pagado = (float) $orden->pagos->sum('monto');
        $saldo = round($total - $pagado, 2);

        if ($data['monto'] > $saldo + 0.01) {
            return response()->json([
                'message' => "El monto supera el saldo pendiente de \${$saldo}.",
            ], 422);
        }

        $movimiento = MovimientoCaja::create([...$data, 'tipo' => 'ingreso']);

        return response()->json($movimiento->load(['ordenTrabajo.vehiculo.cliente', 'ordenTrabajo.cliente']), 201);
    }

    public function destroy(Request $request, MovimientoCaja $movimiento): JsonResponse
    {
        if ($movimiento->tipo === 'egreso' && $movimiento->compra_id) {
            return response()->json([
                'message' => 'Este egreso viene de una compra. Editá el estado de pago de la compra en vez de borrarlo acá.',
            ], 422);
        }

        $movimiento->delete();

        return response()->json(['message' => 'Movimiento eliminado.']);
    }

    public function resumen(Request $request): JsonResponse
    {
        $desde = $request->date('desde') ?? now()->startOfMonth();
        $hasta = $request->date('hasta') ?? now()->endOfDay();
        $tallerId = app(CurrentTaller::class)->id();

        $ingresos = (float) MovimientoCaja::where('tipo', 'ingreso')
            ->whereBetween('fecha', [$desde, $hasta])->sum('monto');

        $egresos = (float) MovimientoCaja::where('tipo', 'egreso')
            ->whereBetween('fecha', [$desde, $hasta])->sum('monto');

        $porMetodo = MovimientoCaja::where('tipo', 'ingreso')
            ->whereBetween('fecha', [$desde, $hasta])
            ->selectRaw('metodo, SUM(monto) as total')
            ->groupBy('metodo')
            ->get()
            ->map(fn ($p) => ['metodo' => $p->metodo, 'total' => (float) $p->total])
            ->values();

        return response()->json([
            'desde' => $desde->toDateString(),
            'hasta' => $hasta->toDateString(),
            'ingresos' => $ingresos,
            'egresos' => $egresos,
            'balance' => round($ingresos - $egresos, 2),
            'por_metodo' => $porMetodo,
            // Filter "still owed" in SQL via indexed correlated subqueries
            // instead of scanning every order ever created. Only delivered
            // orders count: charging happens at delivery, so work in progress
            // (pendiente/en_ejecucion/terminado) is not a pending collection.
            'cobros_pendientes' => OrdenTrabajo::query()
                ->where('estado', 'entregado')
                ->whereRaw(
                    "(select coalesce(sum(io.cantidad * io.precio), 0) from items_orden io where io.orden_id = ordenes_trabajo.id and io.taller_id = {$tallerId})
                       > (select coalesce(sum(m.monto), 0) from movimientos_caja m where m.orden_id = ordenes_trabajo.id and m.tipo = 'ingreso' and m.taller_id = {$tallerId})"
                )
                ->with(['vehiculo.cliente', 'cliente', 'items', 'pagos'])
                ->orderByDesc('id')
                ->limit(20)
                ->get()
                ->map(fn (OrdenTrabajo $o) => [
                    'id' => $o->id,
                    'cliente' => $o->cliente?->nombre ?? $o->vehiculo?->cliente?->nombre,
                    'vehiculo' => $o->vehiculo ? trim("{$o->vehiculo->marca} {$o->vehiculo->modelo}") : '',
                    'total' => $o->total,
                    'pagado' => $o->total_pagado,
                    'saldo' => $o->saldo_pendiente,
                ])
                ->values(),
        ]);
    }
}
