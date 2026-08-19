<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ConfiguracionTest extends TestCase
{
    use RefreshDatabase;

    public function test_show_creates_default_row_the_first_time(): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => 'empleado']), ['*']);

        $response = $this->getJson('/api/configuracion');

        $response->assertOk();
        $this->assertSame('Mi taller', $response->json('nombre_negocio'));
        $this->assertDatabaseCount('configuraciones', 1);
    }

    public function test_empleado_cannot_update_business_name(): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => 'empleado']), ['*']);

        $this->putJson('/api/configuracion', ['nombre_negocio' => 'Nuevo nombre'])->assertForbidden();
    }

    public function test_admin_can_update_business_name(): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => 'admin']), ['*']);

        $response = $this->putJson('/api/configuracion', ['nombre_negocio' => 'Impulsa Motors']);

        $response->assertOk();
        $this->assertSame('Impulsa Motors', $response->json('nombre_negocio'));
        $this->assertDatabaseHas('configuraciones', ['nombre_negocio' => 'Impulsa Motors']);
        $this->assertDatabaseCount('configuraciones', 1);
    }
}
