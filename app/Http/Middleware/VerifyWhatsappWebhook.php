<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Validates that a WhatsApp Cloud API webhook delivery actually comes from
 * Meta by checking the X-Hub-Signature-256 header (HMAC-SHA256 of the raw
 * request body signed with the Meta app secret).
 */
class VerifyWhatsappWebhook
{
    public function handle(Request $request, Closure $next): Response
    {
        $appSecret = config('services.whatsapp.app_secret');
        $signature = $request->header('X-Hub-Signature-256');

        if (! $appSecret || ! $signature || ! preg_match('/^sha256=(.+)$/', $signature, $m)) {
            return response()->json(['message' => 'No autorizado.'], 401);
        }

        $expected = hash_hmac('sha256', $request->getContent(), $appSecret);

        if (! hash_equals($expected, $m[1])) {
            return response()->json(['message' => 'No autorizado.'], 401);
        }

        return $next($request);
    }
}
