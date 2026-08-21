<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class WhatsAppService
{
    private const GRAPH_VERSION = 'v21.0';

    // $phoneNumberId: el número desde el que se responde es el mismo que
    // recibió el mensaje (cada taller tiene el suyo) — por eso lo pasa el
    // caller en vez de leerlo siempre de un único config global. El token de
    // acceso sí sigue siendo global: todos los números de WhatsApp de la
    // plataforma cuelgan de la misma app/system user de Meta.
    public function sendText(string $to, string $text, ?string $phoneNumberId = null): bool
    {
        $token = config('services.whatsapp.token');
        $phoneNumberId ??= config('services.whatsapp.phone_number_id');

        if (! $token || ! $phoneNumberId || trim($text) === '') {
            return false;
        }

        try {
            $response = Http::withToken($token)
                ->acceptJson()
                ->post("https://graph.facebook.com/".self::GRAPH_VERSION."/{$phoneNumberId}/messages", [
                    'messaging_product' => 'whatsapp',
                    'to' => $to,
                    'type' => 'text',
                    'text' => ['body' => $text],
                ]);

            if ($response->failed()) {
                Log::warning('WhatsApp: fallo al enviar mensaje', [
                    'to' => $to,
                    'status' => $response->status(),
                    'error' => $response->json('error.message') ?? $response->body(),
                ]);

                return false;
            }

            return true;
        } catch (\Throwable $e) {
            Log::error('WhatsApp: excepción al enviar mensaje', ['to' => $to, 'error' => $e->getMessage()]);

            return false;
        }
    }
}
