<?php

namespace App\Http\Controllers;

use App\Models\Cliente;
use App\Models\OrdenTrabajo;
use App\Models\Repuesto;
use App\Models\Turno;
use App\Support\CurrentTaller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class DashboardController extends Controller
{
    private const RANGOS = ['dia', 'semana', 'mes'];

    public function index(Request $request): JsonResponse
    {
        $rango = in_array($request->query('rango'), self::RANGOS, true) ? $request->query('rango') : 'semana';
        $tallerId = app(CurrentTaller::class)->id();

        // Hit on every login/navigation but doesn't need to be second-fresh —
        // short TTL protects the DB even if a query below isn't perfectly tuned.
        // Cache key includes rango and taller_id so switching the filter
        // doesn't serve a stale range, and one taller never gets served
        // another taller's cached dashboard.
        $payload = Cache::remember("dashboard:index:{$tallerId}:{$rango}", 30, fn () => $this->build($rango));

        return response()->json($payload);
    }

    private function build(string $rango): array
    {
        $tallerId = app(CurrentTaller::class)->id();
        $hoyInicio = now()->startOfDay();
        $hoyFin = now()->endOfDay();

        [$rangoInicio, $rangoFin] = match ($rango) {
            'dia' => [$hoyInicio, $hoyFin],
            'mes' => [now()->startOfMonth(), now()->endOfMonth()],
            default => [now()->startOfWeek(), now()->endOfWeek()],
        };

        // El stat card "Turnos hoy" siempre es de hoy, independiente del
        // filtro elegido para la lista de abajo.
        $turnosHoyCount = Turno::whereBetween('fecha_hora', [$hoyInicio, $hoyFin])
            ->where('estado', 'confirmado')
            ->count();

        $turnosRango = Turno::with(['vehiculo', 'cliente', 'servicio'])
            ->whereBetween('fecha_hora', [$rangoInicio, $rangoFin])
            ->where('estado', 'confirmado')
            ->orderBy('fecha_hora')
            ->get()
            ->map(fn (Turno $turno) => [
                'id' => $turno->id,
                'fecha' => $turno->fecha_hora->format('Y-m-d'),
                'hora' => $turno->fecha_hora->format('H:i'),
                'cliente' => $turno->cliente?->nombre ?? $turno->vehiculo?->cliente?->nombre,
                'vehiculo' => $turno->vehiculo
                    ? trim("{$turno->vehiculo->marca} {$turno->vehiculo->modelo}")
                    : '',
                'servicio' => $turno->servicio->nombre,
                'origen' => $turno->origen,
            ]);

        // Bound the kanban to open work plus recently-closed orders — an
        // unbounded "Entregado" column going back years isn't useful on a
        // live dashboard and forces a full-table scan on every load.
        $ordenesPorEstado = OrdenTrabajo::with(['vehiculo', 'cliente', 'asignado'])
            ->where(function ($query) {
                $query->whereIn('estado', ['pendiente', 'en_ejecucion', 'terminado'])
                    ->orWhere('updated_at', '>=', now()->subDays(30));
            })
            ->get()
            ->groupBy('estado')
            ->map(function ($ordenes) {
                return $ordenes->map(fn (OrdenTrabajo $orden) => [
                    'id' => $orden->id,
                    'cliente' => $orden->cliente?->nombre ?? $orden->vehiculo?->cliente?->nombre,
                    'vehiculo' => $orden->vehiculo
                        ? trim("{$orden->vehiculo->marca} {$orden->vehiculo->modelo}")
                        : '',
                    'asignado' => $orden->asignado?->name,
                ])->values();
            });

        $stockBajo = Repuesto::with('proveedor')
            ->whereColumn('stock_actual', '<=', 'stock_minimo')
            ->orderBy('stock_actual')
            ->limit(5)
            ->get()
            ->map(fn (Repuesto $repuesto) => [
                'id' => $repuesto->id,
                'nombre' => $repuesto->nombre,
                'stock_actual' => $repuesto->stock_actual,
                'stock_minimo' => $repuesto->stock_minimo,
            ]);

        // Filter for "still owed" at the SQL level (indexed correlated
        // subqueries) instead of loading every order with its items+pagos
        // into PHP just to compute saldo_pendiente and discard most rows.
        // Only delivered orders count: charging happens at delivery, so work
        // in progress (pendiente/en_ejecucion/terminado) is not a pending
        // collection yet.
        $cobrosPendientes = OrdenTrabajo::query()
            ->where('estado', 'entregado')
            ->whereRaw(
                "(select coalesce(sum(io.cantidad * io.precio), 0) from items_orden io where io.orden_id = ordenes_trabajo.id and io.taller_id = {$tallerId})
                   > (select coalesce(sum(m.monto), 0) from movimientos_caja m where m.orden_id = ordenes_trabajo.id and m.tipo = 'ingreso' and m.taller_id = {$tallerId})"
            )
            ->with(['vehiculo', 'cliente', 'items', 'pagos'])
            ->orderByDesc('id')
            ->limit(5)
            ->get()
            ->map(fn (OrdenTrabajo $orden) => [
                'id' => $orden->id,
                'cliente' => $orden->cliente?->nombre ?? $orden->vehiculo?->cliente?->nombre,
                'vehiculo' => $orden->vehiculo ? trim("{$orden->vehiculo->marca} {$orden->vehiculo->modelo}") : '',
                'saldo' => $orden->saldo_pendiente,
            ]);

        return [
            'rango' => $rango,
            'stats' => [
                'turnos_hoy' => $turnosHoyCount,
                'en_ejecucion' => OrdenTrabajo::where('estado', 'en_ejecucion')->count(),
                'sin_asignar' => Turno::where('estado', 'pendiente_asignar')->count(),
            ],
            'turnos' => $turnosRango,
            'ordenes' => [
                'pendiente' => $ordenesPorEstado->get('pendiente', collect())->values()->toArray(),
                'en_ejecucion' => $ordenesPorEstado->get('en_ejecucion', collect())->values()->toArray(),
                'terminado' => $ordenesPorEstado->get('terminado', collect())->values()->toArray(),
                'entregado' => $ordenesPorEstado->get('entregado', collect())->values()->toArray(),
            ],
            'alertas' => [
                'stock_bajo' => $stockBajo,
                'cobros_pendientes' => $cobrosPendientes,
                // Clientes con autos cargados que todavía no tienen un turno
                // activo (por asignar o confirmado): pendientes de agendar.
                'clientes_sin_turno' => Cliente::query()
                    ->whereRaw(
                        "NOT EXISTS (
                            SELECT 1
                              FROM turnos t
                             WHERE t.estado IN ('pendiente_asignar', 'confirmado')
                               AND t.taller_id = {$tallerId}
                               AND (t.cliente_id = clientes.id
                                    OR t.vehiculo_id IN (
                                        SELECT cv.vehiculo_id
                                          FROM cliente_vehiculo cv
                                         WHERE cv.cliente_id = clientes.id
                                    ))
                        )"
                    )
                    ->count(),
            ],
        ];
    }
}
