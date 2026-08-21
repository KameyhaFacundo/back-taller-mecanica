<?php

namespace App\Services;

use App\Models\Configuracion;
use App\Models\Turno;
use Carbon\Carbon;

/**
 * Single source of truth for workshop availability. Días laborables y
 * horario salen de la Configuración de cada taller (dias_laborables,
 * hora_apertura, hora_cierre) — con fallback a lun-vie 8 a 20 si el taller
 * todavía no tiene fila de configuración. Usado por la web agenda y el bot
 * de WhatsApp, así ambos siempre muestran los mismos huecos libres.
 */
final class DisponibilidadService
{
    private const DEFAULT_DIAS = [1, 2, 3, 4, 5];
    private const DEFAULT_APERTURA = '08:00';
    private const DEFAULT_CIERRE = '20:00';

    /** @return Carbon[] free slot start times for the given day. */
    public function huecosLibres(int $duracionMin, string $fecha): array
    {
        $dia = Carbon::parse($fecha)->startOfDay();

        if (! $this->esDiaLaborable($dia)) {
            return [];
        }

        $duracion = max(1, $duracionMin);
        [$horaInicio, $horaFin] = $this->rangoHorario($dia);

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
        for ($inicio = $horaInicio->copy(); $inicio->copy()->addMinutes($duracion)->lte($horaFin); $inicio->addMinutes(30)) {
            $fin = $inicio->copy()->addMinutes($duracion);

            if ($this->slotLibre($inicio, $fin, $ocupados)) {
                $huecos[] = $inicio->copy();
            }
        }

        return $huecos;
    }

    /** True si el slot (inicio + duración total del/los servicio/s) está ocupado. */
    public function estaOcupado(int $duracionMin, Carbon $inicio, ?Turno $excluir = null): bool
    {
        if (! $this->esDiaLaborable($inicio)) {
            return true;
        }

        $duracion = max(1, $duracionMin);
        $fin = $inicio->copy()->addMinutes($duracion);

        [$horaInicio, $horaFin] = $this->rangoHorario($inicio);
        if ($inicio->lt($horaInicio) || $fin->gt($horaFin)) {
            return true;
        }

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

    private function configuracion(): ?Configuracion
    {
        return Configuracion::query()->first();
    }

    private function esDiaLaborable(Carbon $dia): bool
    {
        $dias = $this->configuracion()?->dias_laborables ?: self::DEFAULT_DIAS;

        return in_array($dia->dayOfWeek, array_map('intval', $dias), true);
    }

    /** @return Carbon[] [inicio, fin] del rango horario del día indicado. */
    private function rangoHorario(Carbon $dia): array
    {
        $configuracion = $this->configuracion();
        $apertura = $configuracion?->hora_apertura ?: self::DEFAULT_APERTURA;
        $cierre = $configuracion?->hora_cierre ?: self::DEFAULT_CIERRE;

        return [
            $dia->copy()->setTimeFromTimeString($apertura),
            $dia->copy()->setTimeFromTimeString($cierre),
        ];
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
