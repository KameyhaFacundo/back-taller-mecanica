<?php

namespace Tests\Feature;

use App\Models\Taller;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SuscripcionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Sin access_token configurado, MercadoPagoService corta antes de
        // pegarle a la API (fail-safe real, no solo de test) — así que
        // Http::fake() nunca llegaría a interceptar nada sin esto.
        config(['services.mercadopago.access_token' => 'test-token']);
    }

    private function tallerConUsuario(array $atributos = []): array
    {
        $taller = Taller::create(array_merge([
            'nombre' => 'Taller de prueba',
            'slug' => 'test-'.Str::random(10),
        ], $atributos));
        $user = User::factory()->create();
        $taller->usuarios()->attach($user->id, ['role' => 'admin']);

        return [$taller, $user];
    }

    public function test_a_taller_within_trial_can_use_the_panel_normally(): void
    {
        [$taller, $user] = $this->tallerConUsuario(['trial_termina_en' => now()->addDays(5)]);
        Sanctum::actingAs($user, ['*']);

        $this->getJson('/api/servicios')->assertOk();
    }

    public function test_a_taller_past_trial_without_subscription_is_blocked_with_402(): void
    {
        [$taller, $user] = $this->tallerConUsuario(['trial_termina_en' => now()->subDay()]);
        Sanctum::actingAs($user, ['*']);

        $response = $this->getJson('/api/servicios');

        $response->assertStatus(402);
    }

    public function test_estado_and_checkout_stay_reachable_even_when_blocked(): void
    {
        Http::fake([
            'https://api.mercadopago.com/preapproval' => Http::response(['id' => 'pre_123', 'init_point' => 'https://mp.example/checkout/pre_123'], 201),
        ]);

        [$taller, $user] = $this->tallerConUsuario(['trial_termina_en' => now()->subDay()]);
        Sanctum::actingAs($user, ['*']);

        $estado = $this->getJson('/api/suscripcion/estado');
        $estado->assertOk();
        $estado->assertJsonPath('vencida', true);

        $checkout = $this->postJson('/api/suscripcion/checkout');
        $checkout->assertOk();
        $checkout->assertJsonStructure(['init_point']);
        $this->assertSame('pre_123', $taller->fresh()->mp_preapproval_id);
    }

    public function test_a_taller_with_active_subscription_is_never_blocked_regardless_of_trial(): void
    {
        [$taller, $user] = $this->tallerConUsuario([
            'trial_termina_en' => now()->subDays(30),
            'suscripcion_estado' => 'activa',
        ]);
        Sanctum::actingAs($user, ['*']);

        $this->getJson('/api/servicios')->assertOk();
    }

    public function test_checkout_reports_failure_when_mercadopago_rejects_the_request(): void
    {
        Http::fake([
            'https://api.mercadopago.com/preapproval' => Http::response(['message' => 'invalid token'], 401),
        ]);

        [$taller, $user] = $this->tallerConUsuario();
        Sanctum::actingAs($user, ['*']);

        $response = $this->postJson('/api/suscripcion/checkout');

        $response->assertStatus(502);
        $this->assertNull($taller->fresh()->mp_preapproval_id);
    }

    public function test_webhook_activates_a_subscription_when_preapproval_is_authorized(): void
    {
        Http::fake([
            'https://api.mercadopago.com/preapproval/pre_456' => Http::response([
                'id' => 'pre_456',
                'status' => 'authorized',
                'external_reference' => null,
            ], 200),
        ]);

        [$taller] = $this->tallerConUsuario(['mp_preapproval_id' => 'pre_456']);

        $this->postSignedMercadoPagoWebhook('preapproval', 'pre_456');

        $this->assertSame('activa', $taller->fresh()->suscripcion_estado);
    }

    public function test_webhook_records_a_payment_and_pushes_next_due_date(): void
    {
        [$taller] = $this->tallerConUsuario();

        Http::fake([
            'https://api.mercadopago.com/v1/payments/pay_789' => Http::response([
                'id' => 'pay_789',
                'status' => 'approved',
                'external_reference' => (string) $taller->id,
            ], 200),
        ]);

        $this->postSignedMercadoPagoWebhook('payment', 'pay_789');

        $fresh = $taller->fresh();
        $this->assertSame('activa', $fresh->suscripcion_estado);
        $this->assertNotNull($fresh->ultimo_pago_en);
        $this->assertNotNull($fresh->proximo_pago_en);
    }

    public function test_webhook_rejects_a_request_with_an_invalid_signature(): void
    {
        config(['services.mercadopago.webhook_secret' => 'el-secreto']);

        $response = $this->postJson('/api/webhooks/mercadopago?type=payment&data.id=pay_1', [], [
            'x-signature' => 'ts=1,v1=firma-invalida',
            'x-request-id' => 'req-1',
        ]);

        $response->assertStatus(401);
    }

    private function postSignedMercadoPagoWebhook(string $type, string $dataId): void
    {
        $secret = 'el-secreto';
        config(['services.mercadopago.webhook_secret' => $secret]);

        $ts = (string) time();
        $requestId = 'req-'.Str::random(8);
        $manifest = 'id:'.strtolower($dataId).';request-id:'.$requestId.';ts:'.$ts.';';
        $signature = hash_hmac('sha256', $manifest, $secret);

        $this->postJson("/api/webhooks/mercadopago?type={$type}&data.id={$dataId}", [], [
            'x-signature' => "ts={$ts},v1={$signature}",
            'x-request-id' => $requestId,
        ])->assertOk();
    }
}
