<?php

namespace App\Http\Controllers;

use App\Http\Middleware\VerifyMercadoPagoWebhook;
use App\Models\Taller;
use App\Services\MercadoPagoService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class MercadoPagoWebhookController extends Controller
{
    public function __construct(private MercadoPagoService $mercadoPago)
    {
    }

    // MP solo manda el tipo de evento y un ID — nunca hay que confiar en el
    // payload del webhook en sí, siempre se le vuelve a preguntar a la API
    // por el estado real antes de tocar la suscripción de un taller.
    public function recibir(Request $request): JsonResponse
    {
        $type = $request->query('type') ?? $request->input('type');
        $dataId = VerifyMercadoPagoWebhook::extraerDataId($request) ?? $request->input('data.id');

        if ($type === 'preapproval') {
            $this->procesarPreapproval((string) $dataId);
        } elseif ($type === 'payment') {
            $this->procesarPago((string) $dataId);
        }

        return response()->json(['ok' => true]);
    }

    private function procesarPreapproval(string $preapprovalId): void
    {
        $preapproval = $this->mercadoPago->obtenerPreapproval($preapprovalId);

        if (! $preapproval) {
            Log::warning('MercadoPago webhook: no se pudo obtener el preapproval', ['id' => $preapprovalId]);

            return;
        }

        $taller = Taller::withoutGlobalScopes()->where('mp_preapproval_id', $preapprovalId)->first()
            ?? Taller::withoutGlobalScopes()->find($preapproval['external_reference'] ?? null);

        if (! $taller) {
            Log::warning('MercadoPago webhook: preapproval sin taller asociado', ['id' => $preapprovalId]);

            return;
        }

        if ($preapproval['status'] === 'authorized') {
            $taller->update([
                'mp_preapproval_id' => $preapprovalId,
                'suscripcion_estado' => 'activa',
            ]);
        } elseif (in_array($preapproval['status'], ['cancelled', 'paused'], true)) {
            $taller->update(['suscripcion_estado' => 'vencida']);
        }
    }

    private function procesarPago(string $paymentId): void
    {
        $pago = $this->mercadoPago->obtenerPago($paymentId);

        if (! $pago || $pago['status'] !== 'approved') {
            return;
        }

        // El pago recurrente de una suscripción trae el preapproval_id en
        // metadata / point_of_interaction según el flujo; external_reference
        // es el que seteamos nosotros al crear el preapproval, más confiable.
        $tallerId = $pago['external_reference'] ?? null;
        $taller = $tallerId ? Taller::withoutGlobalScopes()->find($tallerId) : null;

        if (! $taller) {
            Log::warning('MercadoPago webhook: pago sin taller asociado', ['payment_id' => $paymentId]);

            return;
        }

        $taller->update([
            'suscripcion_estado' => 'activa',
            'ultimo_pago_en' => now(),
            'proximo_pago_en' => now()->addMonth(),
        ]);
    }
}
