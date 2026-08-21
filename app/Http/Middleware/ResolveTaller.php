<?php

namespace App\Http\Middleware;

use App\Support\CurrentTaller;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ResolveTaller
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $memberships = $user->talleres;

        $tallerId = $request->header('X-Taller-Id');

        if (! $tallerId) {
            if ($memberships->count() !== 1) {
                return response()->json([
                    'message' => 'Se requiere seleccionar un taller.',
                    'memberships' => $memberships->map(fn ($t) => [
                        'taller_id' => $t->id,
                        'nombre' => $t->nombre,
                        'slug' => $t->slug,
                        'role' => $t->pivot->role,
                    ]),
                ], 422);
            }

            $taller = $memberships->first();
        } else {
            $taller = $memberships->firstWhere('id', (int) $tallerId);

            if (! $taller) {
                return response()->json(['message' => 'No pertenecés a ese taller.'], 403);
            }
        }

        // El login ya bloquea entrar a un taller pausado, pero un token ya
        // emitido seguía funcionando sin límite: pausar un taller desde
        // Superadmin no cortaba el acceso de quienes ya tenían sesión abierta.
        if (! $taller->activo) {
            return response()->json(['message' => 'Este taller está pausado. Contactá al administrador.'], 403);
        }

        app(CurrentTaller::class)->set($taller);
        $request->attributes->set('taller_role', $taller->pivot->role);

        // /suscripcion/* queda exento a propósito: es la única forma de que
        // un taller bloqueado pueda consultar su estado y pagar para
        // destrabarse — bloquearla también dejaría sin salida al usuario.
        if ($taller->suscripcionVencida() && ! $request->is('api/suscripcion/*')) {
            return response()->json(['message' => 'Tu período de prueba venció. Suscribite para seguir usando el sistema.'], 402);
        }

        return $next($request);
    }
}
