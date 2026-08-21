<?php

namespace Tests\Feature;

use App\Models\Cliente;
use App\Models\Configuracion;
use App\Models\Servicio;
use App\Models\Turno;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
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

    public function test_webhook_rutea_el_mensaje_al_taller_dueno_del_numero(): void
    {
        config(['services.whatsapp.app_secret' => 'app-secret']);

        $tallerA = $this->bindTaller();
        Configuracion::create(['nombre_negocio' => 'Taller A', 'whatsapp_phone_number_id' => '111222333']);
        $servicioA = Servicio::create(['nombre' => 'Unico de A', 'duracion_min' => 30, 'precio_base' => 100, 'autogestionable' => true]);

        // Otro taller con su propio número y su propio servicio — si el
        // ruteo fallara y todo cayera al mismo contexto, el bot vería (o
        // mezclaría) los servicios de este taller B también.
        $this->bindTaller();
        Configuracion::create(['nombre_negocio' => 'Taller B', 'whatsapp_phone_number_id' => '999888777']);
        Servicio::create(['nombre' => 'Unico de B', 'duracion_min' => 30, 'precio_base' => 100, 'autogestionable' => true]);

        $body = $this->payloadWhatsapp('111222333', self::TELEFONO, 'hola');
        $firma = 'sha256='.hash_hmac('sha256', json_encode($body), 'app-secret');

        $this->postJson('/api/publico/whatsapp/webhook', $body, ['X-Hub-Signature-256' => $firma])
            ->assertOk()
            ->assertJson(['recibidos' => 1]);

        $sesion = Cache::get('bot_wa_'.self::TELEFONO);
        $this->assertSame([$servicioA->id], $sesion['servicios'] ?? null, 'El bot debe quedar armado solo con el servicio del taller dueño del número.');
    }

    public function test_webhook_ignora_mensajes_de_un_numero_sin_taller_asignado(): void
    {
        config(['services.whatsapp.app_secret' => 'app-secret']);

        $body = $this->payloadWhatsapp('numero-no-registrado', self::TELEFONO, 'hola');
        $firma = 'sha256='.hash_hmac('sha256', json_encode($body), 'app-secret');

        $this->postJson('/api/publico/whatsapp/webhook', $body, ['X-Hub-Signature-256' => $firma])
            ->assertOk()
            ->assertJson(['recibidos' => 0]);

        $this->assertNull(Cache::get('bot_wa_'.self::TELEFONO), 'Un número no asignado a ningún taller no debe procesar nada.');
    }

    private function payloadWhatsapp(string $phoneNumberId, string $telefono, string $mensaje): array
    {
        return [
            'object' => 'whatsapp_business_account',
            'entry' => [[
                'id' => 'entry-1',
                'changes' => [[
                    'field' => 'messages',
                    'value' => [
                        'metadata' => ['phone_number_id' => $phoneNumberId],
                        'messages' => [[
                            'id' => 'wamid.'.uniqid(),
                            'from' => $telefono,
                            'type' => 'text',
                            'text' => ['body' => $mensaje],
                        ]],
                    ],
                ]],
            ]],
        ];
    }

    public function test_cliente_nuevo_reserva_un_turno_por_whatsapp(): void
    {
        $this->bindLegacyTaller();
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
        $this->bindLegacyTaller();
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