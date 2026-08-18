<?php

namespace App\Http\Controllers;

use App\Models\Proveedor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class ProveedorController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = Proveedor::with(['telefonos', 'emails'])->withCount('repuestos')->orderBy('nombre');

        if ($request->filled('q')) {
            $q = $request->string('q');
            $query->where(fn ($qq) => $qq->where('nombre', 'like', "%{$q}%")
                ->orWhere('codigo', 'like', "%{$q}%")
                ->orWhere('cuit', 'like', "%{$q}%")
                ->orWhereHas('telefonos', fn ($tq) => $tq->where('telefono', 'like', "%{$q}%")));
        }

        return response()->json($query->paginate($request->integer('per_page', 25)));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validateData($request);

        $proveedor = DB::transaction(function () use ($data) {
            $proveedor = Proveedor::create($this->proveedorFields($data));
            $this->syncTelefonos($proveedor, $data['telefonos'] ?? []);
            $this->syncEmails($proveedor, $data['emails'] ?? []);

            return $proveedor;
        });

        return response()->json($proveedor->load(['telefonos', 'emails']), 201);
    }

    public function show(Proveedor $proveedor): JsonResponse
    {
        return response()->json($proveedor->load(['telefonos', 'emails', 'repuestos', 'compras']));
    }

    public function update(Request $request, Proveedor $proveedor): JsonResponse
    {
        $data = $this->validateData($request, $proveedor);

        DB::transaction(function () use ($proveedor, $data) {
            $proveedor->update($this->proveedorFields($data));
            if (array_key_exists('telefonos', $data)) {
                $this->syncTelefonos($proveedor, $data['telefonos']);
            }
            if (array_key_exists('emails', $data)) {
                $this->syncEmails($proveedor, $data['emails']);
            }
        });

        return response()->json($proveedor->load(['telefonos', 'emails']));
    }

    public function destroy(Request $request, Proveedor $proveedor): JsonResponse
    {
        $proveedor->delete();

        return response()->json(['message' => 'Proveedor eliminado.']);
    }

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
                    [
                        'nombre' => $row['nombre'] ?? null,
                        'codigo' => $row['codigo'] ?? null,
                        'domicilio' => $row['domicilio'] ?? null,
                        'cuit' => $row['cuit'] ?? null,
                        'telefonos' => $telefonos,
                        'emails' => $emails,
                    ],
                    [
                        'nombre' => ['required', 'string', 'max:255'],
                        'codigo' => ['nullable', 'string', 'max:50'],
                        'domicilio' => ['nullable', 'string', 'max:255'],
                        'cuit' => ['nullable', 'string', 'max:20'],
                        'telefonos' => ['array'],
                        'telefonos.*' => ['required', 'string', 'max:50', 'distinct'],
                        'emails' => ['array'],
                        'emails.*' => ['required', 'email', 'max:255', 'distinct'],
                    ]
                );

                if ($validator->fails()) {
                    $errores[] = 'Fila '.($index + 1).': '.$validator->errors()->first();
                    continue;
                }

                $data = $validator->validated();
                $proveedor = Proveedor::create($this->proveedorFields($data));
                $this->syncTelefonos($proveedor, $data['telefonos'] ?? []);
                $this->syncEmails($proveedor, $data['emails'] ?? []);
                $creados++;
            }
        });

        return response()->json(['creados' => $creados, 'fallos' => count($errores), 'errores' => $errores]);
    }

    private function validateData(Request $request, ?Proveedor $proveedor = null): array
    {
        return $request->validate([
            'nombre' => [$proveedor ? 'sometimes' : 'required', 'string', 'max:255'],
            'codigo' => ['sometimes', 'nullable', 'string', 'max:50'],
            'domicilio' => ['sometimes', 'nullable', 'string', 'max:255'],
            'cuit' => ['sometimes', 'nullable', 'string', 'max:20'],
            'telefonos' => ['sometimes', 'array'],
            'telefonos.*' => ['required', 'string', 'max:50', 'distinct'],
            'emails' => ['sometimes', 'array'],
            'emails.*' => ['required', 'email', 'max:255', 'distinct'],
        ]);
    }

    private function proveedorFields(array $data): array
    {
        return [
            'nombre' => $data['nombre'] ?? null,
            'codigo' => $data['codigo'] ?? null,
            'domicilio' => $data['domicilio'] ?? null,
            'cuit' => $data['cuit'] ?? null,
        ];
    }

    private function syncTelefonos(Proveedor $proveedor, array $telefonos): void
    {
        $proveedor->telefonos()->delete();
        foreach ($telefonos as $telefono) {
            $proveedor->telefonos()->create(['telefono' => $telefono]);
        }
    }

    private function syncEmails(Proveedor $proveedor, array $emails): void
    {
        $proveedor->emails()->delete();
        foreach ($emails as $email) {
            $proveedor->emails()->create(['email' => $email]);
        }
    }

    private function splitList(array|string $value): array
    {
        $parts = is_array($value) ? $value : preg_split('/[,;]+/', $value);

        return array_values(array_filter(array_map('trim', $parts), fn ($v) => $v !== ''));
    }
}