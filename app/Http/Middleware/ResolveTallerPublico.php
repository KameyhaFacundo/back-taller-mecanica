<?php

namespace App\Http\Middleware;

use App\Models\Taller;
use App\Support\CurrentTaller;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ResolveTallerPublico
{
    // Links/QR codes printed before multi-tenancy existed carry no ?taller=
    // param at all — they must keep working exactly as before, so an absent
    // param resolves to the one taller that existed pre-migration.
    private const SLUG_LEGACY = 'legacy';

    public function handle(Request $request, Closure $next): Response
    {
        $slug = $request->query('taller', self::SLUG_LEGACY);

        $taller = Taller::where('slug', $slug)->first();

        if (! $taller) {
            return response()->json(['message' => 'Taller no encontrado.'], 404);
        }

        if (! $taller->activo) {
            return response()->json(['message' => 'Este taller está temporalmente fuera de servicio.'], 403);
        }

        app(CurrentTaller::class)->set($taller);

        return $next($request);
    }
}
