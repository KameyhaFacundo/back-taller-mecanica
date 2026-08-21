<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Valida que una notificación de webhook de Mercado Pago venga realmente de
 * MP, verificando el header x-signature (HMAC-SHA256 sobre un manifest con
 * el data.id, el x-request-id y el timestamp, firmado con la clave secreta
 * configurada en el panel de MP). Mismo patrón que VerifyWhatsappWebhook.
 *
 * https://www.mercadopago.com.ar/developers/es/docs/your-integrations/notifications/webhooks
 */
class VerifyMercadoPagoWebhook
{
    public function handle(Request $request, Closure $next): Response
    {
        $secret = config('services.mercadopago.webhook_secret');
        $signatureHeader = $request->header('x-signature');
        $requestId = $request->header('x-request-id');
        $dataId = self::extraerDataId($request);

        if (! $secret || ! $signatureHeader || ! $requestId || ! $dataId) {
            return response()->json(['message' => 'No autorizado.'], 401);
        }

        $parts = [];
        foreach (explode(',', $signatureHeader) as $chunk) {
            [$key, $value] = array_pad(explode('=', $chunk, 2), 2, null);
            if ($key !== null && $value !== null) {
                $parts[trim($key)] = trim($value);
            }
        }

        $ts = $parts['ts'] ?? null;
        $v1 = $parts['v1'] ?? null;

        if (! $ts || ! $v1) {
            return response()->json(['message' => 'No autorizado.'], 401);
        }

        $manifest = 'id:'.strtolower($dataId).';request-id:'.$requestId.';ts:'.$ts.';';
        $expected = hash_hmac('sha256', $manifest, $secret);

        if (! hash_equals($expected, $v1)) {
            return response()->json(['message' => 'No autorizado.'], 401);
        }

        return $next($request);
    }

    // PHP convierte los puntos de los nombres de parámetros del query string
    // en guiones bajos al parsearlo (?data.id=x llega como $_GET['data_id']),
    // así que $request->query('data.id') nunca lo encuentra. Hay que leer el
    // query string crudo.
    public static function extraerDataId(Request $request): ?string
    {
        if (preg_match('/(?:^|&)data\.id=([^&]*)/', $request->server('QUERY_STRING', ''), $m)) {
            return urldecode($m[1]);
        }

        return $request->query('id');
    }
}
