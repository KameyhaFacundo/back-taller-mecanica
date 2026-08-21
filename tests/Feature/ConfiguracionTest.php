<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ConfiguracionTest extends TestCase
{
    use RefreshDatabase;

    private function horarioPayload(array $overrides = []): array
    {
        return array_merge([
            'nombre_negocio' => 'Impulsa Motors',
            'dias_laborables' => [1, 2, 3, 4, 5],
            'hora_apertura' => '08:00',
            'hora_cierre' => '20:00',
        ], $overrides);
    }

    public function test_show_creates_default_row_the_first_time(): void
    {
        $this->actingAsTaller([], 'empleado');

        $response = $this->getJson('/api/configuracion');

        $response->assertOk();
        $this->assertSame('Mi taller', $response->json('nombre_negocio'));
        $this->assertSame('Lun a Vie · 08:00 a 20:00', $response->json('horario'));
        $this->assertDatabaseCount('configuraciones', 1);
    }

    public function test_empleado_cannot_update_business_name(): void
    {
        $this->actingAsTaller([], 'empleado');

        $this->putJson('/api/configuracion', $this->horarioPayload())->assertForbidden();
    }

    public function test_admin_can_update_business_name(): void
    {
        $this->actingAsTaller([], 'admin');

        $response = $this->putJson('/api/configuracion', $this->horarioPayload());

        $response->assertOk();
        $this->assertSame('Impulsa Motors', $response->json('nombre_negocio'));
        $this->assertDatabaseHas('configuraciones', ['nombre_negocio' => 'Impulsa Motors']);
        $this->assertDatabaseCount('configuraciones', 1);
    }

    public function test_admin_can_set_custom_dias_y_horario(): void
    {
        $this->actingAsTaller([], 'admin');

        $response = $this->putJson('/api/configuracion', $this->horarioPayload([
            'dias_laborables' => [1, 3, 5],
            'hora_apertura' => '09:00',
            'hora_cierre' => '13:00',
        ]));

        $response->assertOk();
        $this->assertSame('Lun, Mié y Vie · 09:00 a 13:00', $response->json('horario'));
    }

    public function test_hora_cierre_must_be_after_hora_apertura(): void
    {
        $this->actingAsTaller([], 'admin');

        $response = $this->putJson('/api/configuracion', $this->horarioPayload([
            'hora_apertura' => '18:00',
            'hora_cierre' => '09:00',
        ]));

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['hora_cierre']);
    }

    public function test_public_endpoint_exposes_computed_horario_but_not_the_raw_fields(): void
    {
        $this->actingAsTaller([], 'admin');
        $this->putJson('/api/configuracion', $this->horarioPayload());
        $slug = app(\App\Support\CurrentTaller::class)->taller()->slug;

        $response = $this->getJson('/api/publico/perfil?taller='.$slug);

        $response->assertOk();
        $response->assertJsonPath('horario', 'Lun a Vie · 08:00 a 20:00');
        $response->assertJsonMissingPath('dias_laborables');
        $response->assertJsonMissingPath('whatsapp_phone_number_id');
    }
}
