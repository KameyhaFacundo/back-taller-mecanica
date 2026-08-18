<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Guards the public WhatsApp webhook endpoints — these create real
 * Cliente/Vehiculo/Turno records from free-text input and must only be
 * reachable by the actual WhatsApp bridge, not anyone who finds the URL.
 */
class VerifyWhatsappSecret
{
    public function handle(Request $request, Closure $next): Response
    {
        $expected = config('services.whatsapp.webhook_secret');

        if (! $expected || ! hash_equals($expected, (string) $request->header('X-Whatsapp-Secret'))) {
            return response()->json(['message' => 'No autorizado.'], 401);
        }

        return $next($request);
    }
}
