<?php

namespace App\Http\Controllers;

use App\Models\Cliente;
use App\Models\Vehiculo;
use App\Support\CurrentTaller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class ClienteController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = Cliente::with(['vehiculos', 'telefonos', 'emails'])
            ->addSelect('clientes.*')
            // Deuda total por cliente en una sola subquery: por cada orden, el
            // total de items menos lo pagado (solo cobros del cliente).
            ->addSelect(DB::raw('(' . $this->saldoTotalSubquery() . ') as saldo_total'))
            // "Tiene turno" = existe un turno activo (por asignar o confirmado)
            // para el cliente o para alguno de sus vehículos. Con eso el
            // frontend puede marcar/agendar a los que todavía no.
            ->addSelect(DB::raw($this->tieneTurnoSql() . ' as tiene_turno'))
            ->orderBy('nombre');

        if ($request->filled('q')) {
            $q = $request->string('q');
            $query->where(fn ($qq) => $qq->where('nombre', 'like', "%{$q}%")
                ->orWhereHas('telefonos', fn ($tq) => $tq->where('telefono', 'like', "%{$q}%")));
        }

        if ($request->boolean('sin_turno')) {
            $query->whereRaw('NOT ' . $this->tieneTurnoSql());
        }

        // The Clientes page shows each client's vehicles inline (not just a
        // count), so the nested `vehiculos` eager load stays — pagination is
        // what actually bounds the response size here, not trimming relations.
        return response()->json($query->paginate($request->integer('per_page', 25)));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validateData($request);

        $cliente = DB::transaction(function () use ($data) {
            $cliente = Cliente::create(['nombre' => $data['nombre']]);
            $this->syncTelefonos($cliente, $data['telefonos']);
            $this->syncEmails($cliente, $data['emails'] ?? []);

            return $cliente;
        });

        return response()->json($cliente->load(['vehiculos', 'telefonos', 'emails']), 201);
    }

    public function show(Cliente $cliente): JsonResponse
    {
        $cliente->load([
            'telefonos',
            'emails',
            // Historial completo del cliente: por cada auto, sus órdenes con
            // items y pagos (para total/pagado/saldo) — solo las que le
            // pertenecen (snapshot del dueño al crearse la orden).
            'vehiculos.ordenesTrabajo' => fn ($q) => $q
                ->where('cliente_id', $cliente->id)
                ->with(['items', 'pagos'])
                ->orderByDesc('id'),
        ]);

        $cliente->setAttribute(
            'saldo_total',
            round($cliente->vehiculos->flatMap(fn ($v) => $v->ordenesTrabajo)->sum(fn ($o) => $o->saldo_pendiente), 2)
        );

        return response()->json($cliente);
    }

    public function update(Request $request, Cliente $cliente): JsonResponse
    {
        $data = $this->validateData($request, $cliente);

        DB::transaction(function () use ($cliente, $data) {
            if (array_key_exists('nombre', $data)) {
                $cliente->update(['nombre' => $data['nombre']]);
            }
            if (array_key_exists('telefonos', $data)) {
                $this->syncTelefonos($cliente, $data['telefonos']);
            }
            if (array_key_exists('emails', $data)) {
                $this->syncEmails($cliente, $data['emails']);
            }
        });

        return response()->json($cliente->load(['vehiculos', 'telefonos', 'emails']));
    }

    public function destroy(Request $request, Cliente $cliente): JsonResponse
    {
        $cliente->delete();

        return response()->json(['message' => 'Cliente eliminado.']);
    }

    /**
     * Link a vehicle to a client. If the patente already exists in the
     * catalog (the vehicle was created for someone else), just attach it to
     * this client too — a vehicle can have several owners. Otherwise create it.
     */
    public function agregarVehiculo(Request $request, Cliente $cliente): JsonResponse
    {
        $data = $request->validate([
            'marca' => ['required', 'string', 'max:100'],
            'modelo' => ['required', 'string', 'max:100'],
            'anio' => ['nullable', 'integer', 'min:1900', 'max:2100'],
            'patente' => ['required', 'string', 'max:20'],
            'kilometros' => ['nullable', 'integer', 'min:0'],
            'imagen_url' => ['nullable', 'url', 'max:500'],
        ]);

        $data['patente'] = strtoupper($data['patente']);
        $vehiculo = Vehiculo::firstWhere('patente', $data['patente']);

        if (! $vehiculo) {
            $vehiculo = Vehiculo::create($data);
        }

        if (! $vehiculo->clientes()->whereKey($cliente->id)->exists()) {
            $vehiculo->clientes()->attach($cliente->id);
        }

        if ($vehiculo->cliente_id === null) {
            $vehiculo->update(['cliente_id' => $cliente->id]);
        }

        return response()->json($vehiculo->load(['cliente', 'clientes']), 201);
    }

    /**
     * Unlink a vehicle from a client. The vehicle stays in the catalog (its
     * history belongs to the vehicle). If the client was the principal owner,
     * the next linked owner becomes principal.
     */
    public function quitarVehiculo(Cliente $cliente, Vehiculo $vehiculo): JsonResponse
    {
        $vehiculo->clientes()->detach($cliente->id);

        if ($vehiculo->cliente_id === $cliente->id) {
            $vehiculo->update(['cliente_id' => $vehiculo->clientes()->first()?->id]);
        }

        return response()->json(['message' => 'Vehículo desvinculado del cliente.']);
    }

    /**
     * Bulk import — one DB transaction and one HTTP round-trip for the whole
     * batch, instead of the frontend looping createCliente() per row.
     */
    public function import(Request $request): JsonResponse
    {
        $request->validate(['rows' => ['required', 'array']]);

        $creados = 0;
        $errores = [];

        DB::transaction(function () use ($request, &$creados, &$errores) {
            foreach ($request->input('rows') as $index => $row) {
                // Excel cells are flat strings — a row's "telefonos"/"emails"
                // column may hold several values separated by , or ;.
                $telefonos = $this->splitList($row['telefonos'] ?? $row['telefono'] ?? '');
                $emails = $this->splitList($row['emails'] ?? $row['email'] ?? '');

                $validator = Validator::make(
                    ['nombre' => $row['nombre'] ?? null, 'telefonos' => $telefonos, 'emails' => $emails],
                    [
                        'nombre' => ['required', 'string', 'max:255'],
                        'telefonos' => ['required', 'array', 'min:1'],
                        'telefonos.*' => ['required', 'string', 'max:50', 'distinct', Rule::unique('cliente_telefonos', 'telefono')->where('taller_id', app(CurrentTaller::class)->id())],
                        'emails' => ['sometimes', 'array'],
                        'emails.*' => ['required', 'email', 'max:255', 'distinct'],
                    ]
                );

                if ($validator->fails()) {
                    $errores[] = 'Fila '.($index + 1).': '.$validator->errors()->first();
                    continue;
                }

                $data = $validator->validated();
                $cliente = Cliente::create(['nombre' => $data['nombre']]);
                $this->syncTelefonos($cliente, $data['telefonos']);
                $this->syncEmails($cliente, $data['emails'] ?? []);
                $creados++;
            }
        });

        return response()->json(['creados' => $creados, 'fallos' => count($errores), 'errores' => $errores]);
    }

    private function saldoTotalSubquery(): string
    {
        // Solo órdenes entregadas: se cobra al entregar, así que el trabajo en
        // curso (pendiente/en_ejecucion/terminado) todavía no es una deuda.
        // taller_id se repite explícito en cada join: estas subqueries no
        // pasan por el scope global de Eloquent (son SQL crudo).
        $tallerId = app(CurrentTaller::class)->id();

        return <<<SQL
            SELECT COALESCE(SUM(
                (SELECT COALESCE(SUM(io.cantidad * io.precio), 0)
                   FROM items_orden io
                  WHERE io.orden_id = ordenes_trabajo.id
                    AND io.taller_id = {$tallerId})
                - (SELECT COALESCE(SUM(mc.monto), 0)
                   FROM movimientos_caja mc
                  WHERE mc.orden_id = ordenes_trabajo.id
                    AND mc.tipo = 'ingreso'
                    AND mc.taller_id = {$tallerId})
            ), 0)
              FROM ordenes_trabajo
             WHERE ordenes_trabajo.cliente_id = clientes.id
               AND ordenes_trabajo.estado = 'entregado'
               AND ordenes_trabajo.taller_id = {$tallerId}
        SQL;
    }

    private function tieneTurnoSql(): string
    {
        $tallerId = app(CurrentTaller::class)->id();

        return <<<SQL
            EXISTS (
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
            )
        SQL;
    }

    private function validateData(Request $request, ?Cliente $cliente = null): array
    {
        $telefonoUnique = Rule::unique('cliente_telefonos', 'telefono')
            ->where('taller_id', app(CurrentTaller::class)->id())
            ->where(fn ($query) => $cliente ? $query->where('cliente_id', '<>', $cliente->id) : $query);

        return $request->validate([
            'nombre' => [$cliente ? 'sometimes' : 'required', 'string', 'max:255'],
            'telefonos' => [$cliente ? 'sometimes' : 'required', 'array', 'min:1'],
            'telefonos.*' => ['required', 'string', 'max:50', 'distinct', $telefonoUnique],
            'emails' => ['sometimes', 'array'],
            'emails.*' => ['required', 'email', 'max:255', 'distinct'],
        ]);
    }

    private function syncTelefonos(Cliente $cliente, array $telefonos): void
    {
        $cliente->telefonos()->delete();
        foreach ($telefonos as $telefono) {
            $cliente->telefonos()->create(['telefono' => $telefono]);
        }
    }

    private function syncEmails(Cliente $cliente, array $emails): void
    {
        $cliente->emails()->delete();
        foreach ($emails as $email) {
            $cliente->emails()->create(['email' => $email]);
        }
    }

    private function splitList(array|string $value): array
    {
        $parts = is_array($value) ? $value : preg_split('/[,;]+/', $value);

        return array_values(array_filter(array_map('trim', $parts), fn ($v) => $v !== ''));
    }
}
