<?php

namespace App\Http\Controllers;

use App\Models\Cliente;
use App\Models\Servicio;
use App\Models\Turno;
use App\Models\Vehiculo;
use App\Services\DisponibilidadService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class WhatsAppController extends Controller
{
    private const MAX_OPCIONES = 5;
    private const DIAS_A_ANALIZAR = 14;

    public function mensaje(Request $request): JsonResponse
    {
        Carbon::setLocale('es');

        $data = $request->validate([
            'telefono' => ['required', 'string', 'max:50'],
            'mensaje' => ['required', 'string', 'max:1000'],
        ]);

        $telefono = $this->normalizarTelefono($data['telefono']);
        $mensaje = trim($data['mensaje']);
        $session = Cache::get("bot_wa_{$telefono}", []);

        $respuesta = $this->procesar($mensaje, $session, $telefono);

        Cache::put("bot_wa_{$telefono}", $session, now()->addHours(6));

        return response()->json([
            'respuesta' => $respuesta['texto'],
            'opciones' => $respuesta['opciones'] ?? [],
            'turno_creado' => $respuesta['turno_creado'] ?? false,
            'servicios' => $respuesta['servicios'] ?? null,
        ]);
    }

    public function horarios(Request $request): JsonResponse
    {
        Carbon::setLocale('es');

        $data = $request->validate([
            'servicio_id' => ['required', 'exists:servicios,id'],
        ]);

        $servicio = Servicio::findOrFail($data['servicio_id']);

        if (! $servicio->autogestionable) {
            return response()->json(['message' => 'Este servicio no se agenda por WhatsApp.'], 422);
        }

        return response()->json([
            'servicio' => $servicio->only(['id', 'nombre', 'duracion_min']),
            'horarios' => $this->obtenerHorarios($servicio),
        ]);
    }

    private function procesar(string $mensaje, array &$session, string $telefono): array
    {
        $texto = mb_strtolower($mensaje, 'UTF-8');

        if (empty($session['paso'])) {
            return $this->iniciarConversacion($mensaje, $session);
        }

        return match ($session['paso']) {
            'servicio' => $this->elegirServicio($mensaje, $session, $telefono),
            'horario' => $this->elegirHorario($mensaje, $session, $telefono),
            'datos' => $this->recibirDatos($mensaje, $session, $telefono),
            'confirmar' => $this->confirmarTurno($mensaje, $session, $telefono),
            default => $this->reiniciar($mensaje, $session),
        };
    }

    private function iniciarConversacion(string $mensaje, array &$session): array
    {
        $servicios = $this->serviciosAutogestionables();

        if ($servicios->isEmpty()) {
            return ['texto' => 'Hola 👋. Todavía no hay servicios disponibles para agendar por WhatsApp. Escribinos en horario de atención.'];
        }

        $session['paso'] = 'servicio';
        $session['servicios'] = $servicios->pluck('id')->all();

        $menu = "Hola 👋, soy el asistente del taller.\n\n¿Qué servicio querés agendar?\n\n";
        foreach ($servicios as $index => $servicio) {
            $menu .= "{$index}. {$servicio->nombre} (aprox. {$servicio->duracion_min} min)\n";
        }
        $menu .= "\nRespondé con el número del servicio.";

        return ['texto' => $menu, 'servicios' => $servicios];
    }

    private function elegirServicio(string $mensaje, array &$session, string $telefono): array
    {
        $servicios = Servicio::whereIn('id', $session['servicios'] ?? [])->where('autogestionable', true)->orderBy('id')->get();

        $indice = $this->parsearNumero($mensaje);
        $servicio = $indice !== null && $indice >= 0 && $indice < $servicios->count()
            ? $servicios->values()->get($indice)
            : $servicios->firstWhere('nombre', $this->titleCase($mensaje));

        if (! $servicio) {
            return ['texto' => 'No entendí el servicio. Respondé con el número de la lista (0, 1, 2…).'];
        }

        $horarios = $this->obtenerHorarios($servicio);

        if (empty($horarios)) {
            return ['texto' => "Por ahora no hay horarios libres para *{$servicio->nombre}* en los próximos días. Escribinos y te conseguimos un hueco. 🛠️"];
        }

        $session['paso'] = 'horario';
        $session['servicio_id'] = $servicio->id;
        $session['horarios'] = array_values($horarios);

        $opciones = "Perfecto. Para *{$servicio->nombre}* te propongo estos horarios:\n\n";
        foreach ($horarios as $index => $h) {
            $opciones .= "{$index}. {$h['label']}\n";
        }
        $opciones .= "\nRespondé con el número del horario que más te convenga.";

        return ['texto' => $opciones, 'opciones' => $horarios];
    }

    private function elegirHorario(string $mensaje, array &$session, string $telefono): array
    {
        $horarios = $session['horarios'] ?? [];
        if (empty($horarios)) {
            return $this->reiniciar($mensaje, $session);
        }

        $indice = $this->parsearNumero($mensaje);
        if ($indice === null || $indice < 0 || $indice >= count($horarios)) {
            return ['texto' => 'Elegí el número del horario que te sirva (0, 1, 2…).'];
        }

        $horario = $horarios[$indice];
        $session['paso'] = 'datos';
        $session['fecha_hora'] = $horario['fecha_hora'];

        $cliente = Cliente::whereHas('telefonos', fn ($q) => $q->where('telefono', $telefono))->first();

        if ($cliente && $cliente->vehiculos()->exists()) {
            $vehiculo = $cliente->vehiculos()->first();
            $session['paso'] = 'confirmar';
            $session['cliente_id'] = $cliente->id;
            $session['vehiculo_id'] = $vehiculo->id;

            return [
                'texto' => "Te reconozco, {$cliente->nombre} 😀.\n\nConfirmá tu turno:\n📅 *{$horario['label']}*\n🚗 {$vehiculo->marca} {$vehiculo->modelo} ({$vehiculo->patente})\n\nRespondé *SÍ* para confirmar o *NO* para cancelar.",
            ];
        }

        return [
            'texto' => "Anotado el *{$horario['label']}* 📅.\n\n¿Sos nuevo? Contame en una sola línea:\n*Nombre, marca modelo, patente*\n\nEjemplo: `Juan Pérez, Fiat Cronos, ABC123`",
        ];
    }

    private function recibirDatos(string $mensaje, array &$session, string $telefono): array
    {
        $horario = $session['fecha_hora'] ?? null;
        if (! $horario) {
            return $this->reiniciar($mensaje, $session);
        }

$partes = $this->parsearDatosCliente($mensaje, $telefono);
        if (! $partes) {
            return ['texto' => 'Me faltan datos. Escribí en este formato: `Nombre, Marca Modelo, PATENTE`. Por ejemplo: `Juan Pérez, Fiat Cronos, ABC123`'];
        }

        $servicio = Servicio::find($session['servicio_id']);
        if ((new DisponibilidadService())->estaOcupado($servicio->duracion_min, Carbon::parse($horario))) {
            $session['paso'] = 'horario';

            return ['texto' => 'Ese horario se acaba de ocupar 😕. Elegí otro de la lista:'];
        }

        try {
            $turno = DB::transaction(function () use ($partes, $horario, $session, $telefono) {
                $cliente = Cliente::whereHas('telefonos', fn ($q) => $q->where('telefono', $telefono))->first();
                if (! $cliente) {
                    $cliente = Cliente::create(['nombre' => $partes['nombre']]);
                    $cliente->telefonos()->create(['telefono' => $telefono]);
                }
                $vehiculo = Vehiculo::where('patente', mb_strtoupper($partes['patente']))->first();
                if (! $vehiculo) {
                    $vehiculo = Vehiculo::create([
                        'cliente_id' => $cliente->id,
                        'marca' => $partes['marca'],
                        'modelo' => $partes['modelo'],
                        'patente' => mb_strtoupper($partes['patente']),
                    ]);
                }

                return Turno::create([
                    'vehiculo_id' => $vehiculo->id,
                    'cliente_id' => $cliente->id,
                    'servicio_id' => $session['servicio_id'],
                    'fecha_hora' => $horario,
                    'estado' => 'confirmado',
                    'origen' => 'whatsapp',
                ]);
            });

            $turno->servicios()->sync([$session['servicio_id']]);

            $session = [];
            $this->limpiarSession($telefono);

            return [
                'texto' => "✅ *¡Turno confirmado!*\n\n📅 {$this->formatearFechaHumana($turno->fecha_hora)}\n🛠️ Servicio: {$servicio?->nombre}\n\nTe esperamos. ¡Gracias por elegirnos! 🚗",
                'turno_creado' => true,
            ];
        } catch (\Throwable $e) {
            return ['texto' => 'Hubo un problema al reservar el turno. Escribinos por WhatsApp y lo resolvemos enseguida. 🙏'];
        }
    }

    private function confirmarTurno(string $mensaje, array &$session, string $telefono): array
    {
        $texto = mb_strtolower(trim($mensaje), 'UTF-8');

        if (in_array($texto, ['si', 'sí', 'confirmar', 'dale', 'ok', 'confirmo', 's'], true)) {
            $servicio = Servicio::find($session['servicio_id']);
            $disponibilidad = new DisponibilidadService();

            // Re-verifico el slot: pudo haberse ocupado entre la oferta y la
            // confirmación (la fecha guardada ya fue evaluada libre antes).
            if ($disponibilidad->estaOcupado($servicio->duracion_min, Carbon::parse($session['fecha_hora']))) {
                $session['paso'] = 'horario';

                return ['texto' => 'Ese horario se acaba de ocupar 😕. Elegí otro de la lista:'];
            }

            $turno = Turno::create([
                'vehiculo_id' => $session['vehiculo_id'],
                'cliente_id' => $session['cliente_id'] ?? null,
                'servicio_id' => $session['servicio_id'],
                'fecha_hora' => $session['fecha_hora'],
                'estado' => 'confirmado',
                'origen' => 'whatsapp',
            ]);
            $turno->servicios()->sync([$session['servicio_id']]);

            $session = [];
            $this->limpiarSession($telefono);

            return [
                'texto' => "✅ *¡Turno confirmado!*\n\n📅 {$this->formatearFechaHumana($turno->fecha_hora)}\n🛠️ Servicio: {$servicio?->nombre}\n\nTe esperamos. ¡Gracias por elegirnos! 🚗",
                'turno_creado' => true,
            ];
        }

        $session = [];
        $this->limpiarSession($telefono);

        return ['texto' => 'Sin problema, cancelamos la reserva. Si necesitás algo más, escribinos. 🙌'];
    }

    private function reiniciar(string $mensaje, array &$session): array
    {
        $session = [];
        return $this->iniciarConversacion($mensaje, $session);
    }

    private function obtenerHorarios(Servicio $servicio): array
    {
        $disponibilidad = new DisponibilidadService();
        $disponibles = [];

        $fecha = Carbon::today();

        for ($dia = 0; $dia < self::DIAS_A_ANALIZAR && count($disponibles) < self::MAX_OPCIONES; $dia++) {
            $candidato = $fecha->copy()->addDays($dia);

            if ($candidato->isWeekend()) {
                continue;
            }

            foreach ($disponibilidad->huecosLibres($servicio->duracion_min, $candidato->toDateString()) as $inicio) {
                $disponibles[] = [
                    'fecha_hora' => $inicio->toDateTimeString(),
                    'label' => $inicio->translatedFormat('l d/m \a \l\a\s H:i'),
                ];

                if (count($disponibles) >= self::MAX_OPCIONES) {
                    break;
                }
            }
        }

        return $disponibles;
    }

    private function serviciosAutogestionables()
    {
        return Servicio::where('autogestionable', true)->orderBy('id')->get();
    }

    private function parsearDatosCliente(string $mensaje, string $telefono): ?array
    {
        $partes = array_values(array_filter(array_map('trim', explode(',', $mensaje)), fn ($p) => $p !== ''));

        if (count($partes) < 2) {
            return null;
        }

        $nombre = $partes[0];

        $patente = null;
        if (preg_match('/([a-z]{2,3}[0-9]{2,3}[a-z]{0,2})/i', $mensaje, $m)) {
            $patente = strtoupper($m[1]);
        }

        $partesAuto = array_values(array_filter(explode(' ', $partes[1] ?? ''), fn ($p) => $p !== ''));
        $marca = $partesAuto[0] ?? 'Auto';
        $modelo = implode(' ', array_slice($partesAuto, 1)) ?: '—';

        if (! $patente) {
            return null;
        }

        return ['nombre' => $nombre, 'marca' => $marca, 'modelo' => $modelo, 'patente' => $patente];
    }

    private function parsearNumero(string $mensaje): ?int
    {
        if (preg_match('/^(\d{1,2})[\s.!]*$/', trim($mensaje), $m)) {
            return (int) $m[1];
        }
        return null;
    }

    private function normalizarTelefono(string $telefono): string
    {
        return preg_replace('/\D/', '', $telefono);
    }

    private function limpiarSession(string $telefono): void
    {
        Cache::forget("bot_wa_{$telefono}");
    }

    private function formatearFechaHumana(Carbon $fecha): string
    {
        return $fecha->translatedFormat('l d/m \a \l\a\s H:i');
    }

    private function titleCase(string $texto): string
    {
        return mb_convert_case(trim($texto), MB_CASE_TITLE, 'UTF-8');
    }
}