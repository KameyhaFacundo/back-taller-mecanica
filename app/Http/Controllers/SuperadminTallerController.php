<?php

namespace App\Http\Controllers;

use App\Models\Cliente;
use App\Models\MovimientoCaja;
use App\Models\OrdenTrabajo;
use App\Models\Taller;
use App\Models\Turno;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SuperadminTallerController extends Controller
{
    public function index(): JsonResponse
    {
        $inicioMes = Carbon::now()->startOfMonth();
        $finMes = Carbon::now()->endOfMonth();

        $talleres = Taller::withCount('usuarios')
            ->orderByDesc('created_at')
            ->get()
            ->map(function (Taller $taller) use ($inicioMes, $finMes) {
                $tallerId = $taller->id;

                $ordenesQuery = OrdenTrabajo::withoutTaller()->where('taller_id', $tallerId);
                $turnosQuery = Turno::withoutTaller()->where('taller_id', $tallerId);
                $ingresosQuery = MovimientoCaja::withoutTaller()->where('taller_id', $tallerId)->where('tipo', 'ingreso');

                $ultimaOrden = (clone $ordenesQuery)->latest('updated_at')->value('updated_at');
                $ultimoTurno = (clone $turnosQuery)->latest('updated_at')->value('updated_at');

                return [
                    'id' => $taller->id,
                    'nombre' => $taller->nombre,
                    'slug' => $taller->slug,
                    'activo' => $taller->activo,
                    'suscripcion_estado' => $taller->suscripcion_estado,
                    'trial_termina_en' => $taller->trial_termina_en,
                    'ultimo_pago_en' => $taller->ultimo_pago_en,
                    'proximo_pago_en' => $taller->proximo_pago_en,
                    'usuarios_count' => $taller->usuarios_count,
                    'clientes_count' => Cliente::withoutTaller()->where('taller_id', $tallerId)->count(),
                    'ordenes_count' => (clone $ordenesQuery)->count(),
                    'ordenes_mes_count' => (clone $ordenesQuery)->whereBetween('created_at', [$inicioMes, $finMes])->count(),
                    'turnos_count' => (clone $turnosQuery)->count(),
                    'turnos_mes_count' => (clone $turnosQuery)->whereBetween('created_at', [$inicioMes, $finMes])->count(),
                    'ingresos_total' => round((float) (clone $ingresosQuery)->sum('monto'), 2),
                    'ingresos_mes' => round((float) (clone $ingresosQuery)->whereBetween('created_at', [$inicioMes, $finMes])->sum('monto'), 2),
                    'ultima_actividad' => collect([$ultimaOrden, $ultimoTurno, $taller->updated_at])->filter()->max()?->toDateTimeString(),
                    'created_at' => $taller->created_at,
                ];
            });

        return response()->json($talleres);
    }

    public function toggleActivo(Taller $taller): JsonResponse
    {
        $taller->update(['activo' => ! $taller->activo]);

        return response()->json([
            'id' => $taller->id,
            'activo' => $taller->activo,
            'message' => $taller->activo ? 'Taller reactivado.' : 'Taller pausado.',
        ]);
    }
}
