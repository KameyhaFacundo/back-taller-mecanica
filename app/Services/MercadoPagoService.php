<?php

namespace App\Services;

use App\Models\Taller;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

// Suscripción recurrente mensual vía la API de Preapproval de Mercado Pago:
// https://www.mercadopago.com.ar/developers/es/reference/subscriptions/_preapproval/post
class MercadoPagoService
{
    private const BASE_URL = 'https://api.mercadopago.com';

    // Crea la suscripción y devuelve el link de checkout (init_point) al que
    // hay que redirigir al usuario para que autorice el débito automático.
    // Devuelve null si la API rechaza el pedido (token inválido, etc.).
    public function crearPreapproval(Taller $taller, User $user, string $backUrl): ?array
    {
        $token = config('services.mercadopago.access_token');

        if (! $token) {
            Log::error('MercadoPago: falta MP_ACCESS_TOKEN, no se puede crear la suscripción.');

            return null;
        }

        $response = Http::withToken($token)
            ->acceptJson()
            ->post(self::BASE_URL.'/preapproval', [
                'reason' => 'Suscripción Gestión de Taller — '.$taller->nombre,
                'external_reference' => (string) $taller->id,
                'payer_email' => $user->email,
                'back_url' => $backUrl,
                'auto_recurring' => [
                    'frequency' => 1,
                    'frequency_type' => 'months',
                    'transaction_amount' => config('services.mercadopago.monto_mensual'),
                    'currency_id' => 'ARS',
                ],
                'status' => 'pending',
            ]);

        if ($response->failed()) {
            Log::error('MercadoPago: fallo al crear preapproval', [
                'taller_id' => $taller->id,
                'status' => $response->status(),
                'body' => $response->body(),
            ]);

            return null;
        }

        return [
            'id' => $response->json('id'),
            'init_point' => $response->json('init_point'),
        ];
    }

    // Se usa desde el webhook: la notificación solo trae un ID, hay que
    // pedirle a la API el estado real antes de confiar en nada.
    public function obtenerPreapproval(string $preapprovalId): ?array
    {
        $token = config('services.mercadopago.access_token');

        if (! $token) {
            return null;
        }

        $response = Http::withToken($token)->acceptJson()->get(self::BASE_URL."/preapproval/{$preapprovalId}");

        return $response->successful() ? $response->json() : null;
    }

    public function obtenerPago(string $paymentId): ?array
    {
        $token = config('services.mercadopago.access_token');

        if (! $token) {
            return null;
        }

        $response = Http::withToken($token)->acceptJson()->get(self::BASE_URL."/v1/payments/{$paymentId}");

        return $response->successful() ? $response->json() : null;
    }
}
