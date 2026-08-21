<?php

namespace App\Http\Controllers;

use App\Models\Configuracion;
use App\Services\WhatsAppService;
use App\Support\CurrentTaller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Receives WhatsApp Cloud API webhooks directly from Meta, forwards each text
 * message to the existing bot conversation flow (WhatsAppController) and
 * sends the bot's reply back to the customer through the Graph API.
 */
class WhatsAppWebhookController extends Controller
{
    private const PROCESADOS_TTL = 86400; // 24 h: evita re-procesar redeliveries de Meta

    public function verificar(Request $request): \Symfony\Component\HttpFoundation\Response
    {
        $mode = $request->query('hub_mode');
        $token = $request->query('hub_verify_token');
        $challenge = $request->query('hub_challenge');

        $expected = config('services.whatsapp.verify_token');

        if ($mode === 'subscribe' && $expected && hash_equals($expected, (string) $token)) {
            return response((string) $challenge)->header('Content-Type', 'text/plain');
        }

        return response('Verificación fallida.', 403);
    }

    public function recibir(Request $request): JsonResponse
    {
        $bot = app(WhatsAppController::class);
        $service = app(WhatsAppService::class);

        $processed = 0;

        foreach ($request->json('entry', []) as $entry) {
            foreach ($entry['changes'] ?? [] as $change) {
                if (($change['field'] ?? null) !== 'messages') {
                    continue;
                }

                // Meta manda el ID interno del número de WhatsApp Business que
                // recibió el mensaje en metadata.phone_number_id — con eso se
                // sabe a qué taller pertenece (cada uno registra el suyo en
                // Configuración). Sin un taller configurado con ese número, el
                // mensaje se ignora: no hay forma segura de saber de quién es.
                $phoneNumberId = $change['value']['metadata']['phone_number_id'] ?? null;
                $configuracion = $phoneNumberId
                    ? Configuracion::withoutTaller()->where('whatsapp_phone_number_id', $phoneNumberId)->first()
                    : null;

                if (! $configuracion) {
                    Log::warning('WhatsApp: mensaje de un phone_number_id sin taller asignado', ['phone_number_id' => $phoneNumberId]);

                    continue;
                }

                app(CurrentTaller::class)->set($configuracion->taller);

                foreach ($change['value']['messages'] ?? [] as $message) {
                    $messageId = $message['id'] ?? null;
                    $from = $message['from'] ?? null;
                    $body = $message['text']['body'] ?? null;

                    if (! $messageId || ! $from || $body === null || $message['type'] !== 'text') {
                        continue;
                    }

                    $cacheKey = "wa_procesado_{$messageId}";
                    if (Cache::has($cacheKey)) {
                        continue;
                    }
                    Cache::put($cacheKey, true, self::PROCESADOS_TTL);

                    try {
                        $internal = Request::create('/internal/whatsapp', 'POST', [
                            'telefono' => $from,
                            'mensaje' => $body,
                        ]);
                        $respuesta = $bot->mensaje($internal)->getData(true);
                        $texto = $respuesta['respuesta'] ?? '';

                        if ($texto !== '') {
                            $service->sendText($from, $texto, $phoneNumberId);
                            $processed++;
                        }
                    } catch (\Throwable $e) {
                        Log::error('WhatsApp: error procesando webhook', [
                            'message_id' => $messageId,
                            'error' => $e->getMessage(),
                        ]);
                    }
                }
            }
        }

        return response()->json(['recibidos' => $processed]);
    }
}
