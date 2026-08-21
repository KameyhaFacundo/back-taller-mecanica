<?php

namespace App\Http\Controllers;

use App\Models\Cliente;
use App\Models\Taller;
use Illuminate\Http\JsonResponse;

class SuperadminTallerController extends Controller
{
    public function index(): JsonResponse
    {
        $talleres = Taller::withCount('usuarios')
            ->orderByDesc('created_at')
            ->get()
            ->map(fn (Taller $taller) => [
                'id' => $taller->id,
                'nombre' => $taller->nombre,
                'slug' => $taller->slug,
                'usuarios_count' => $taller->usuarios_count,
                // withoutTaller: estas cuentas no pasan por el scope global del
                // taller activo del request (no hay uno acá — esta vista cruza
                // todos los tenants a propósito).
                'clientes_count' => Cliente::withoutTaller()->where('taller_id', $taller->id)->count(),
                'created_at' => $taller->created_at,
            ]);

        return response()->json($talleres);
    }
}
