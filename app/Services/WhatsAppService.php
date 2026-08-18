<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class WhatsAppService
{
    private const GRAPH_VERSION = 'v21.0';

    public function sendText(string $to, string $text): bool
    {
        $token = config('services.whatsapp.token');
        $phoneNumberId = config('services.whatsapp.phone_number_id');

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
