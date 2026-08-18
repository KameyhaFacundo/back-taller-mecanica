<?php

namespace App\Services;

use App\Models\Turno;
use Carbon\Carbon;

/**
 * Single source of truth for workshop availability (08:00–20:00, weekdays,
 * service duration per slot). Used by the web agenda and the WhatsApp bot so
 * both always show the same free slots.
 */
final class DisponibilidadService
{
    public const HORA_INICIO = 8;
    public const HORA_FIN = 20;

    /** @return Carbon[] free slot start times for the given day. */
    public function huecosLibres(int $duracionMin, string $fecha): array
    {
        $dia = Carbon::parse($fecha)->startOfDay();

        if ($dia->isWeekend()) {
            return [];
        }

        $duracion = max(1, $duracionMin);

        // Cada turno ocupado bloquea su propia duración total (suma de sus
        // servicios) — un turno con varios servicios debe tapar todas las horas
        // siguientes. whereBetween (en vez de whereDate) permite usar el índice.
        $ocupados = Turno::with(['servicio', 'servicios'])
            ->whereBetween('fecha_hora', [$dia->copy()->startOfDay(), $dia->copy()->endOfDay()])
            ->whereIn('estado', ['pendiente_asignar', 'confirmado', 'completado'])
            ->get()
            ->map(fn (Turno $t) => [
                'inicio' => Carbon::parse($t->fecha_hora),
                'fin' => Carbon::parse($t->fecha_hora)->addMinutes($t->duracion_total),
            ])
            ->all();

        $huecos = [];
        for ($hora = self::HORA_INICIO; $hora + ($duracion / 60) <= self::HORA_FIN; $hora += 0.5) {
            $inicio = $dia->copy()->setTime((int) floor($hora), (int) (($hora - floor($hora)) * 60), 0);
            $fin = $inicio->copy()->addMinutes($duracion);

            if ($this->slotLibre($inicio, $fin, $ocupados)) {
                $huecos[] = $inicio;
            }
        }

        return $huecos;
    }

    /** True si el slot (inicio + duración total del/los servicio/s) está ocupado. */
    public function estaOcupado(int $duracionMin, Carbon $inicio, ?Turno $excluir = null): bool
    {
        $duracion = max(1, $duracionMin);
        $fin = $inicio->copy()->addMinutes($duracion);

        return Turno::with(['servicio', 'servicios'])
            ->whereBetween('fecha_hora', [$inicio->copy()->startOfDay(), $inicio->copy()->endOfDay()])
            ->whereIn('estado', ['pendiente_asignar', 'confirmado', 'completado'])
            ->get()
            // Al editar se excluye el turno propio: su propia ventana no cuenta
            // como "ocupada" para sí mismo.
            ->filter(fn (Turno $t) => !$excluir || $t->id !== $excluir->id)
            ->contains(function (Turno $t) use ($inicio, $fin) {
                $tInicio = Carbon::parse($t->fecha_hora);
                $tFin = $tInicio->copy()->addMinutes($t->duracion_total);
                return $inicio->lt($tFin) && $fin->gt($tInicio);
            });
    }

    private function slotLibre(Carbon $inicio, Carbon $fin, array $ocupados): bool
    {
        foreach ($ocupados as $ocupado) {
            if ($inicio->lt($ocupado['fin']) && $fin->gt($ocupado['inicio'])) {
                return false;
            }
        }

        return true;
    }
}