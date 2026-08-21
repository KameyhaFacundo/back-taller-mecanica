<?php

namespace App\Http\Controllers;

use App\Models\Cliente;
use App\Models\OrdenTrabajo;
use App\Models\Servicio;
use App\Models\Turno;
use App\Models\Vehiculo;
use App\Services\DisponibilidadService;
use App\Support\CurrentTaller;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class TurnoController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = Turno::with(['cliente.telefonos', 'vehiculo.cliente.telefonos', 'servicio', 'servicios', 'ordenTrabajo'])
            ->orderByDesc('fecha_hora');

        if ($request->has('fecha')) {
            $query->whereDate('fecha_hora', $request->date('fecha'));
        }

        if ($request->filled('fecha_desde')) {
            $query->whereDate('fecha_hora', '>=', $request->string('fecha_desde'));
        }

        if ($request->filled('fecha_hasta')) {
            $query->whereDate('fecha_hora', '<=', $request->string('fecha_hasta'));
        }

        if ($request->has('estado')) {
            $query->where('estado', $request->input('estado'));
        }

        return response()->json($query->get());
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validateData($request);
        $data['cliente_id'] = $data['cliente_id'] ?? Vehiculo::findOrFail($data['vehiculo_id'])->cliente_id;

        $servicioIds = $this->resolverServicios($data);
        $data['servicio_id'] = $servicioIds[0] ?? $data['servicio_id'];

        if (empty($servicioIds)) {
            return response()->json(['message' => 'Elegí al menos un servicio para el turno.'], 422);
        }

        if (app(DisponibilidadService::class)->estaOcupado($this->duracionTotal($servicioIds), Carbon::parse($data['fecha_hora']))) {
            return response()->json(['message' => 'El horario elegido ya está ocupado por otro turno.'], 422);
        }

        $turno = Turno::create($data);
        $turno->servicios()->sync($servicioIds);

        return response()->json($turno->load(['cliente.telefonos', 'vehiculo.cliente.telefonos', 'servicio', 'servicios', 'ordenTrabajo']), 201);
    }

    public function show(Turno $turno): JsonResponse
    {
        return response()->json($turno->load(['cliente.telefonos', 'vehiculo.cliente.telefonos', 'servicio', 'servicios', 'ordenTrabajo']));
    }

    public function update(Request $request, Turno $turno): JsonResponse
    {
        $data = $this->validateData($request, $turno);

        // Re-derive the owner snapshot if the vehicle changes before the turno
        // actually happens — the turno hasn't occurred yet, so this is still a
        // scheduling correction, not a historical rewrite.
        if (isset($data['vehiculo_id']) && $data['vehiculo_id'] !== $turno->vehiculo_id && empty($data['cliente_id'])) {
            $data['cliente_id'] = Vehiculo::findOrFail($data['vehiculo_id'])->cliente_id;
        }

        $servicioIds = $this->resolverServicios($data, $turno);
        if (! empty($servicioIds)) {
            $data['servicio_id'] = $servicioIds[0];
        }

        $servicio = isset($data['servicio_id']) ? Servicio::find($data['servicio_id']) : $turno->servicio;
        $duracion = $this->duracionTotal($servicioIds);

        if (app(DisponibilidadService::class)->estaOcupado(
            $duracion,
            Carbon::parse($data['fecha_hora'] ?? $turno->fecha_hora),
            $turno
        )) {
            return response()->json(['message' => 'El horario elegido ya está ocupado por otro turno.'], 422);
        }

        $turno->update($data);
        if (! empty($servicioIds)) {
            $turno->servicios()->sync($servicioIds);
        }

        return response()->json($turno->load(['cliente.telefonos', 'vehiculo.cliente.telefonos', 'servicio', 'servicios', 'ordenTrabajo']));
    }

    public function destroy(Request $request, Turno $turno): JsonResponse
    {
        $turno->delete();

        return response()->json(['message' => 'Turno eliminado.']);
    }

    /**
     * Free slots for a given day, using the same rules as the WhatsApp bot
     * (08:00–20:00, weekday, total duration of the chosen services). No
     * services → 30-min slots.
     */
    public function disponibilidad(Request $request): JsonResponse
    {
        $tallerId = app(CurrentTaller::class)->id();

        $request->validate([
            'fecha' => ['required', 'date'],
            'servicio_id' => ['nullable', Rule::exists('servicios', 'id')->where('taller_id', $tallerId)],
            'servicios' => ['nullable', 'array'],
            'servicios.*' => [Rule::exists('servicios', 'id')->where('taller_id', $tallerId)],
        ]);

        $servicioIds = $this->resolverServicios($request->only(['servicio_id', 'servicios']));
        $huecos = app(DisponibilidadService::class)->huecosLibres($this->duracionTotal($servicioIds), $request->string('fecha'));

        return response()->json([
            'fecha' => $request->string('fecha'),
            'huecos' => array_map(fn (Carbon $h) => $h->format('H:i'), $huecos),
        ]);
    }

    public function cambiarEstado(Request $request, Turno $turno): JsonResponse
    {
        $data = $request->validate([
            'estado' => ['required', Rule::in(['pendiente_asignar', 'confirmado', 'cancelado', 'completado'])],
        ]);

        $turno->update(['estado' => $data['estado']]);

        return response()->json($turno->load(['cliente.telefonos', 'vehiculo.cliente.telefonos', 'servicio', 'servicios', 'ordenTrabajo']));
    }

    public function crearOrden(Request $request, Turno $turno): JsonResponse
    {
        if ($turno->ordenTrabajo) {
            return response()->json(['message' => 'El turno ya tiene una orden de trabajo.'], 422);
        }

        $data = $request->validate([
            'asignado_a' => ['nullable', Rule::exists('taller_user', 'user_id')->where('taller_id', app(CurrentTaller::class)->id())],
        ]);

        $turno->load('servicios');

        $orden = DB::transaction(function () use ($turno, $data) {
            $orden = OrdenTrabajo::create([
                'turno_id' => $turno->id,
                'vehiculo_id' => $turno->vehiculo_id,
                'cliente_id' => $turno->cliente_id,
                'asignado_a' => $data['asignado_a'] ?? null,
                'estado' => 'pendiente',
            ]);

            // Seed the order with each service's catalog price as mano_obra
            // items — still fully editable, just saves re-typing them.
            $servicios = $turno->servicios->isNotEmpty() ? $turno->servicios : collect([$turno->servicio])->filter();
            foreach ($servicios as $servicio) {
                if ($servicio && $servicio->precio_base !== null) {
                    $orden->items()->create([
                        'tipo' => 'mano_obra',
                        'descripcion' => $servicio->nombre,
                        'cantidad' => 1,
                        'precio' => $servicio->precio_base,
                    ]);
                }
            }

            $turno->update(['estado' => 'completado']);

            return $orden;
        });

        return response()->json($orden->load(['turno', 'vehiculo.cliente.telefonos', 'items', 'asignado']), 201);
    }

    public function storePublico(Request $request): JsonResponse
    {
        $data = $request->validate([
            'nombre' => ['required', 'string', 'max:255'],
            'telefono' => ['required', 'string', 'max:50'],
            'marca' => ['required', 'string', 'max:255'],
            'modelo' => ['required', 'string', 'max:255'],
            'patente' => ['required', 'string', 'max:20'],
            'servicio_id' => ['sometimes', 'nullable', 'integer', Rule::exists('servicios', 'id')->where('taller_id', app(CurrentTaller::class)->id())],
            'servicios' => ['sometimes', 'array'],
            'servicios.*' => ['integer', Rule::exists('servicios', 'id')->where('taller_id', app(CurrentTaller::class)->id())],
            'servicio_libre' => ['nullable', 'string', 'max:255'],
            'fecha_hora' => ['required', 'date', 'after:now'],
        ]);

        // Normalizar patente (mayúsculas) y teléfono (sin espacios) para que la
        // deduplicación por patente/teléfono no dependa de cómo tipea el cliente.
        $data['patente'] = mb_strtoupper(trim($data['patente']));
        $data['telefono'] = trim($data['telefono']);

        // Un servicio escrito por el cliente que no está en el catálogo: se
        // reutiliza si ya existe (búsqueda sin distinguir mayúsculas) o se crea
        // con duración por defecto y sin habilitar para autogestión, para que el
        // taller lo vea y pueda ajustarlo/activarlo.
        $servicioIds = $this->resolverServicios($data);
        $servicioLibre = trim((string) ($data['servicio_libre'] ?? ''));
        if ($servicioLibre !== '') {
            $servicio = Servicio::whereRaw('LOWER(nombre) = ?', [mb_strtolower($servicioLibre)])->first();
            if (! $servicio) {
                $servicio = Servicio::create([
                    'nombre' => mb_strtoupper(mb_substr($servicioLibre, 0, 1)).mb_substr($servicioLibre, 1),
                    'duracion_min' => 60,
                    'autogestionable' => false,
                ]);
            }
            $servicioIds = [$servicio->id];
        }

        if (empty($servicioIds)) {
            return response()->json(['message' => 'Elegí al menos un servicio.'], 422);
        }

        // Re-chequear que el horario elegido siga libre (la lista que mostró la
        // web es orientativa; dos personas podrían pedir el mismo hueco).
        $horaPedida = Carbon::parse($data['fecha_hora'])->format('H:i');
        $huecos = app(DisponibilidadService::class)->huecosLibres($this->duracionTotal($servicioIds), Carbon::parse($data['fecha_hora'])->toDateString());
        $huecosISO = array_map(fn (Carbon $h) => $h->format('H:i'), $huecos);
        if (! in_array($horaPedida, $huecosISO, true)) {
            return response()->json([
                'message' => 'Ese horario ya no está disponible. Elegí otro de la lista.',
            ], 422);
        }

        $turno = DB::transaction(function () use ($data, $servicioIds) {
            $cliente = Cliente::whereHas('telefonos', fn ($q) => $q->where('telefono', $data['telefono']))->first();
            if (! $cliente) {
                $cliente = Cliente::create(['nombre' => $data['nombre']]);
                $cliente->telefonos()->create(['telefono' => $data['telefono']]);
            }

            $vehiculo = Vehiculo::firstOrCreate(
                ['patente' => $data['patente']],
                [
                    'cliente_id' => $cliente->id,
                    'marca' => $data['marca'],
                    'modelo' => $data['modelo'],
                ]
            );

            if (! $vehiculo->clientes()->whereKey($cliente->id)->exists()) {
                $vehiculo->clientes()->attach($cliente->id);
            }

            $turno = Turno::create([
                'vehiculo_id' => $vehiculo->id,
                'cliente_id' => $cliente->id,
                'servicio_id' => $servicioIds[0],
                'fecha_hora' => $data['fecha_hora'],
                'estado' => 'pendiente_asignar',
                'origen' => 'web',
            ]);
            $turno->servicios()->sync($servicioIds);

            return $turno;
        });

        return response()->json($turno->load(['cliente.telefonos', 'vehiculo.cliente.telefonos', 'servicio', 'servicios', 'ordenTrabajo']), 201);
    }

    /**
     * Free slots for the public booking page. Same rules as the WhatsApp bot
     * (weekdays 08:00–20:00, total duration of the chosen services). Si el
     * cliente eligió "otro servicio" (no listado), se pasa duracion_min y se
     * calculan los huecos con esa duración estimada.
     */
    public function disponibilidadPublica(Request $request): JsonResponse
    {
        $tallerId = app(CurrentTaller::class)->id();

        $request->validate([
            'fecha' => ['required', 'date'],
            'servicio_id' => ['nullable', Rule::exists('servicios', 'id')->where('taller_id', $tallerId)],
            'servicios' => ['nullable', 'array'],
            'servicios.*' => [Rule::exists('servicios', 'id')->where('taller_id', $tallerId)],
            'duracion_min' => ['nullable', 'integer', 'min:1', 'max:1440'],
        ]);

        $servicioIds = $this->resolverServicios($request->only(['servicio_id', 'servicios']));
        $duracionMin = $request->integer('duracion_min');

        if (empty($servicioIds) && $duracionMin < 1) {
            return response()->json(['message' => 'Elegí al menos un servicio.'], 422);
        }

        $duracion = $duracionMin >= 1 ? $duracionMin : $this->duracionTotal($servicioIds);
        $huecos = app(DisponibilidadService::class)->huecosLibres($duracion, $request->string('fecha'));

        return response()->json([
            'fecha' => $request->string('fecha'),
            'huecos' => array_map(fn (Carbon $h) => $h->format('H:i'), $huecos),
        ]);
    }

    /**
     * Bulk import. Rows must already carry resolved vehiculo_id/servicio_id —
     * the frontend resolves "patente"/"servicio" by name against its
     * already-loaded lists before sending.
     */
    public function import(Request $request): JsonResponse
    {
        $request->validate(['rows' => ['required', 'array']]);

        $creados = 0;
        $errores = [];

        DB::transaction(function () use ($request, &$creados, &$errores) {
            foreach ($request->input('rows') as $index => $row) {
                $tallerId = app(CurrentTaller::class)->id();

                $validator = Validator::make($row, [
                    'vehiculo_id' => ['required', Rule::exists('vehiculos', 'id')->where('taller_id', $tallerId)],
                    'servicio_id' => ['required', Rule::exists('servicios', 'id')->where('taller_id', $tallerId)],
                    'fecha_hora' => ['required', 'date'],
                ]);

                if ($validator->fails()) {
                    $errores[] = 'Fila '.($index + 1).': '.$validator->errors()->first();
                    continue;
                }

                $data = $validator->validated();
                $data['cliente_id'] = Vehiculo::findOrFail($data['vehiculo_id'])->cliente_id;
                $turno = Turno::create($data);
                $turno->servicios()->sync([$data['servicio_id']]);
                $creados++;
            }
        });

        return response()->json(['creados' => $creados, 'fallos' => count($errores), 'errores' => $errores]);
    }

    private function validateData(Request $request, ?Turno $turno = null): array
    {
        $tallerId = app(CurrentTaller::class)->id();

        return $request->validate([
            'vehiculo_id' => ['required', Rule::exists('vehiculos', 'id')->where('taller_id', $tallerId)],
            'cliente_id' => ['nullable', Rule::exists('clientes', 'id')->where('taller_id', $tallerId)],
            'servicio_id' => ['sometimes', 'nullable', Rule::exists('servicios', 'id')->where('taller_id', $tallerId)],
            'servicios' => ['sometimes', 'array'],
            'servicios.*' => [Rule::exists('servicios', 'id')->where('taller_id', $tallerId)],
            'fecha_hora' => ['required', 'date'],
            'estado' => ['sometimes', Rule::in(['pendiente_asignar', 'confirmado', 'cancelado', 'completado'])],
            'origen' => ['sometimes', Rule::in(['auto', 'manual'])],
        ]);
    }

    /** Resuelve los ids de servicios a guardar (nuevo `servicios` o `servicio_id` clásico). */
    private function resolverServicios(array $data, ?Turno $turno = null): array
    {
        $ids = ! empty($data['servicios']) ? $data['servicios'] : (! empty($data['servicio_id']) ? [$data['servicio_id']] : []);
        if (empty($ids) && $turno) {
            $ids = $turno->servicios()->pluck('servicios.id')->all();
        }

        return array_values(array_unique(array_map('intval', $ids)));
    }

    /** Duración total en minutos de los servicios elegidos (30 si no hay ninguno). */
    private function duracionTotal(array $servicioIds): int
    {
        if (empty($servicioIds)) {
            return 30;
        }

        return max(1, (int) Servicio::whereIn('id', $servicioIds)->sum('duracion_min'));
    }
}
