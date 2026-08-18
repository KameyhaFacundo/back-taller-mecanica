<?php

namespace App\Http\Controllers;

use App\Models\Compra;
use App\Models\MovimientoCaja;
use App\Models\OrdenTrabajo;
use App\Models\Repuesto;
use App\Models\Turno;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ReporteController extends Controller
{
    public function financiero(Request $request): JsonResponse
    {
        $desde = $request->date('desde') ?? now()->startOfMonth();
        $hasta = $request->date('hasta') ?? now()->endOfDay();

        $ingresos = (float) MovimientoCaja::where('tipo', 'ingreso')->whereBetween('fecha', [$desde, $hasta])->sum('monto');
        $egresos = (float) Compra::whereBetween('fecha', [$desde, $hasta])->sum('importe');

        $ingresosPorMetodo = MovimientoCaja::where('tipo', 'ingreso')
            ->whereBetween('fecha', [$desde, $hasta])
            ->selectRaw('metodo, SUM(monto) as total')
            ->groupBy('metodo')
            ->pluck('total', 'metodo');

        $comprasPorEstado = Compra::whereBetween('fecha', [$desde, $hasta])
            ->selectRaw('estado_pago, SUM(importe) as total')
            ->groupBy('estado_pago')
            ->pluck('total', 'estado_pago');

        return response()->json([
            'desde' => $desde->toDateString(),
            'hasta' => $hasta->toDateString(),
            'ingresos' => $ingresos,
            'egresos' => $egresos,
            'balance' => round($ingresos - $egresos, 2),
            'ingresos_por_metodo' => $ingresosPorMetodo,
            'compras_por_estado' => $comprasPorEstado,
        ]);
    }

    public function servicios(Request $request): JsonResponse
    {
        $desde = $request->date('desde') ?? now()->startOfMonth();
        $hasta = $request->date('hasta') ?? now()->endOfDay();

        $ordenes = OrdenTrabajo::with(['turno.servicio', 'items'])
            ->whereBetween('created_at', [$desde->startOfDay(), $hasta->endOfDay()])
            ->get();

        $porServicio = $ordenes
            ->filter(fn ($o) => $o->turno?->servicio)
            ->groupBy(fn ($o) => $o->turno->servicio->nombre)
            ->map(fn ($group) => [
                'servicio' => $group->first()->turno->servicio->nombre,
                'cantidad' => $group->count(),
                'total' => round($group->sum(fn ($o) => $o->total), 2),
            ])
            ->sortByDesc('total')
            ->values();

        return response()->json([
            'desde' => $desde->toDateString(),
            'hasta' => $hasta->toDateString(),
            'por_servicio' => $porServicio,
            'total_ordenes' => $ordenes->count(),
            'total_facturado' => round($ordenes->sum(fn ($o) => $o->total), 2),
        ]);
    }

    public function stockBajo(): JsonResponse
    {
        return response()->json(
            Repuesto::with('proveedor')
                ->whereColumn('stock_actual', '<=', 'stock_minimo')
                ->orderBy('stock_actual')
                ->get()
        );
    }

    public function turnosAgenda(Request $request): JsonResponse
    {
        $desde = $request->date('desde') ?? now()->startOfWeek();
        $hasta = $request->date('hasta') ?? now()->endOfWeek();

        return response()->json(
            Turno::with(['vehiculo.cliente', 'cliente', 'servicio'])
                ->whereBetween('fecha_hora', [$desde->startOfDay(), $hasta->endOfDay()])
                ->orderBy('fecha_hora')
                ->get()
        );
    }

    public function tendencia(Request $request): JsonResponse
    {
        $dias = min(max((int) $request->integer('dias', 14) ?: 14, 7), 90);
        $desde = now()->subDays($dias - 1)->startOfDay();
        $hasta = now()->endOfDay();

        $pagos = MovimientoCaja::where('tipo', 'ingreso')
            ->whereBetween('fecha', [$desde, $hasta])
            ->selectRaw('DATE(fecha) as dia, SUM(monto) as total')
            ->groupBy('dia')
            ->pluck('total', 'dia');

        $compras = Compra::whereBetween('fecha', [$desde, $hasta])
            ->selectRaw('DATE(fecha) as dia, SUM(importe) as total')
            ->groupBy('dia')
            ->pluck('total', 'dia');

        $serie = collect();
        for ($i = $dias - 1; $i >= 0; $i--) {
            $dia = now()->subDays($i)->toDateString();
            $serie->push([
                'fecha' => $dia,
                'ingresos' => (float) ($pagos[$dia] ?? 0),
                'egresos' => (float) ($compras[$dia] ?? 0),
            ]);
        }

        return response()->json([
            'dias' => $dias,
            'serie' => $serie,
            'total_ingresos' => (float) $pagos->sum(),
            'total_egresos' => (float) $compras->sum(),
        ]);
    }
}
