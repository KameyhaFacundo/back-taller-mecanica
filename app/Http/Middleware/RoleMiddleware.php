<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RoleMiddleware
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $activeRole = $request->attributes->get('taller_role');

        if (! $activeRole || ! in_array($activeRole, $roles, true)) {
            return response()->json(['message' => 'No tenés permisos para realizar esta acción.'], 403);
        }

        return $next($request);
    }
}
