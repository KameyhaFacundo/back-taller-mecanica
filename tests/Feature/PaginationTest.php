<?php

namespace Tests\Feature;

use App\Models\Cliente;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PaginationTest extends TestCase
{
    use RefreshDatabase;

    public function test_clientes_index_returns_a_paginator_shape(): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => 'admin']), ['*']);

        Cliente::create(['nombre' => 'Cliente A'])->telefonos()->create(['telefono' => '111']);
        Cliente::create(['nombre' => 'Cliente B'])->telefonos()->create(['telefono' => '222']);
        Cliente::create(['nombre' => 'Cliente C'])->telefonos()->create(['telefono' => '333']);

        $response = $this->getJson('/api/clientes?per_page=2');

        $response->assertOk();
        $response->assertJsonStructure(['data', 'current_page', 'last_page', 'per_page', 'total']);
        $this->assertCount(2, $response->json('data'));
        $this->assertSame(3, $response->json('total'));
    }

    public function test_clientes_index_respects_the_q_search_param(): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => 'admin']), ['*']);

        Cliente::create(['nombre' => 'Claudio Perez'])->telefonos()->create(['telefono' => '111']);
        Cliente::create(['nombre' => 'Martín Gómez'])->telefonos()->create(['telefono' => '222']);

        $response = $this->getJson('/api/clientes?q=Claudio');

        $response->assertOk();
        $this->assertCount(1, $response->json('data'));
        $this->assertSame('Claudio Perez', $response->json('data.0.nombre'));
    }
}
