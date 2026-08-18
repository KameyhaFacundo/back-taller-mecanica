<?php

namespace Tests\Feature;

use App\Models\Cliente;
use App\Models\Servicio;
use App\Models\Turno;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WhatsAppTurnoTest extends TestCase
{
    use RefreshDatabase;

    private const SECRETO = 'secreto-test';

    private const TELEFONO = '5491133445566';

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.whatsapp.webhook_secret' => self::SECRETO]);
    }

    public function test_webhook_se_verifica_con_el_token_de_meta(): void
    {
        config(['services.whatsapp.verify_token' => 'token-meta']);

        $this->get('/api/publico/whatsapp/webhook?hub_mode=subscribe&hub_verify_token=token-meta&hub_challenge=RETO123')
            ->assertOk()
            ->assertSee('RETO123');

        $this->get('/api/publico/whatsapp/webhook?hub_mode=subscribe&hub_verify_token=incorrecto&hub_challenge=RETO123')
            ->assertForbidden();
    }

    public function test_webhook_rechaza_payload_sin_firma_valida(): void
    {
        config(['services.whatsapp.app_secret' => 'app-secret']);

        $this->postJson('/api/publico/whatsapp/webhook', [])->assertUnauthorized();

        $body = ['object' => 'whatsapp_business_account', 'entry' => []];
        $this->postJson('/api/publico/whatsapp/webhook', $body, [
            'X-Hub-Signature-256' => 'sha256=hash-invalido',
        ])->assertUnauthorized();
    }

    public function test_webhook_acepta_payload_firmado_por_meta(): void
    {
        config(['services.whatsapp.app_secret' => 'app-secret']);

        $body = ['object' => 'whatsapp_business_account', 'entry' => []];
        $firma = 'sha256='.hash_hmac('sha256', json_encode($body), 'app-secret');

        $this->postJson('/api/publico/whatsapp/webhook', $body, ['X-Hub-Signature-256' => $firma])
            ->assertOk();
    }

    public function test_cliente_nuevo_reserva_un_turno_por_whatsapp(): void
    {
        $servicio = Servicio::create([
            'nombre' => 'Cambio de aceite',
            'duracion_min' => 60,
            'precio_base' => 100,
            'autogestionable' => true,
        ]);

        // 1. Inicio: el bot lista los servicios autogestionables.
        $this->postJson('/api/publico/whatsapp', ['telefono' => self::TELEFONO, 'mensaje' => 'hola'], [
            'X-Whatsapp-Secret' => self::SECRETO,
        ])->assertOk()->assertJsonStructure(['respuesta']);

        // 2. Elegir el servicio (índice 0 de la lista).
        $respuesta = $this->postJson('/api/publico/whatsapp', ['telefono' => self::TELEFONO, 'mensaje' => '0'], [
            'X-Whatsapp-Secret' => self::SECRETO,
        ])->assertOk();

        $horarios = $respuesta->json('opciones');
        $this->assertNotEmpty($horarios, 'El bot debe ofrecer al menos un horario libre.');

        // 3. Elegir el primer horario → como no existe el cliente, pide sus datos.
        $this->postJson('/api/publico/whatsapp', ['telefono' => self::TELEFONO, 'mensaje' => '0'], [
            'X-Whatsapp-Secret' => self::SECRETO,
        ])->assertOk()->assertJsonPath('turno_creado', false);

        // 4. Enviar los datos del cliente en una sola línea → se crea el turno.
        $this->postJson('/api/publico/whatsapp', [
            'telefono' => self::TELEFONO,
            'mensaje' => 'Juan Pérez, Fiat Cronos, ABC123',
        ], [
            'X-Whatsapp-Secret' => self::SECRETO,
        ])->assertOk()->assertJson(['turno_creado' => true]);

        $turno = Turno::first();
        $this->assertNotNull($turno);
        $this->assertSame('confirmado', $turno->estado);
        $this->assertSame('whatsapp', $turno->origen);
        $this->assertTrue(
            $turno->servicios()->where('servicios.id', $servicio->id)->exists(),
            'El turno debe quedar vinculado al servicio en la pivot turno_servicios.'
        );
    }

    public function test_cliente_existente_confirma_directo_sin_reescribir_datos(): void
    {
        $servicio = Servicio::create([
            'nombre' => 'Diagnóstico',
            'duracion_min' => 30,
            'precio_base' => 50,
            'autogestionable' => true,
        ]);

        $cliente = Cliente::create(['nombre' => 'María López']);
        $cliente->telefonos()->create(['telefono' => self::TELEFONO]);
        $cliente->vehiculos()->create(['marca' => 'Renault', 'modelo' => 'Kwid', 'patente' => 'XYZ456']);

        // 1. Inicio.
        $this->postJson('/api/publico/whatsapp', ['telefono' => self::TELEFONO, 'mensaje' => 'hola'], [
            'X-Whatsapp-Secret' => self::SECRETO,
        ])->assertOk();

        // 2. Elegir servicio.
        $this->postJson('/api/publico/whatsapp', ['telefono' => self::TELEFONO, 'mensaje' => '0'], [
            'X-Whatsapp-Secret' => self::SECRETO,
        ])->assertOk();

        // 3. Elegir horario → reconoce al cliente y pide confirmación.
        $this->postJson('/api/publico/whatsapp', ['telefono' => self::TELEFONO, 'mensaje' => '0'], [
            'X-Whatsapp-Secret' => self::SECRETO,
        ])->assertOk()->assertJsonPath('turno_creado', false);

        // 4. Confirmar con "sí".
        $this->postJson('/api/publico/whatsapp', ['telefono' => self::TELEFONO, 'mensaje' => 'sí'], [
            'X-Whatsapp-Secret' => self::SECRETO,
        ])->assertOk()->assertJson(['turno_creado' => true]);

        $turno = Turno::first();
        $this->assertSame($cliente->id, $turno->cliente_id);
        $this->assertSame('confirmado', $turno->estado);
        $this->assertSame('whatsapp', $turno->origen);
        $this->assertDatabaseCount('clientes', 1);
    }
}