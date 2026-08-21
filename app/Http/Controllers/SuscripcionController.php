<?php

namespace App\Http\Controllers;

use App\Services\MercadoPagoService;
use App\Support\CurrentTaller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SuscripcionController extends Controller
{
    public function __construct(private MercadoPagoService $mercadoPago)
    {
    }

    public function estado(): JsonResponse
    {
        $taller = app(CurrentTaller::class)->taller();

        $diasRestantes = $taller->trial_termina_en
            ? max(0, (int) now()->diffInDays($taller->trial_termina_en, false))
            : null;

        return response()->json([
            'estado' => $taller->suscripcion_estado,
            'trial_termina_en' => $taller->trial_termina_en,
            'dias_restantes' => $taller->suscripcion_estado === 'trial' ? $diasRestantes : null,
            'vencida' => $taller->suscripcionVencida(),
            'ultimo_pago_en' => $taller->ultimo_pago_en,
            'proximo_pago_en' => $taller->proximo_pago_en,
            'monto_mensual' => config('services.mercadopago.monto_mensual'),
        ]);
    }

    public function checkout(Request $request): JsonResponse
    {
        $taller = app(CurrentTaller::class)->taller();
        $user = $request->user();

        $backUrl = config('app.frontend_url').'/panel';

        $resultado = $this->mercadoPago->crearPreapproval($taller, $user, $backUrl);

        if (! $resultado) {
            return response()->json(['message' => 'No se pudo iniciar la suscripción. Probá de nuevo en unos minutos.'], 502);
        }

        $taller->update(['mp_preapproval_id' => $resultado['id']]);

        return response()->json(['init_point' => $resultado['init_point']]);
    }
}
