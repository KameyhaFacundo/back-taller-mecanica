<?php

namespace Tests\Feature;

use App\Models\Cliente;
use App\Models\Configuracion;
use App\Models\Servicio;
use App\Models\Taller;
use App\Models\User;
use App\Support\CurrentTaller;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class ResetParaDemoTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_deletes_every_other_taller_and_wipes_the_kept_talleres_data(): void
    {
        $keepSlug = 'test-keep-'.Str::random(8);
        $keep = Taller::create(['nombre' => 'Mi taller', 'slug' => $keepSlug]);
        $otro1 = Taller::create(['nombre' => 'Otro 1', 'slug' => 'test-otro-1-'.Str::random(8)]);
        $otro2 = Taller::create(['nombre' => 'Otro 2', 'slug' => 'test-otro-2-'.Str::random(8)]);

        $adminKeep = User::factory()->create(['email' => 'admin@keep.com']);
        $keep->usuarios()->attach($adminKeep->id, ['role' => 'admin']);

        $userOtro1 = User::factory()->create(['email' => 'solo-en-otro1@x.com']);
        $otro1->usuarios()->attach($userOtro1->id, ['role' => 'admin']);

        // Usuario con membresía en dos talleres: al taller donde también
        // sobrevive no lo debe borrar, aunque pierda la membresía al otro.
        $userAmbos = User::factory()->create(['email' => 'en-ambos@x.com']);
        $otro2->usuarios()->attach($userAmbos->id, ['role' => 'admin']);
        $keep->usuarios()->attach($userAmbos->id, ['role' => 'empleado']);

        app(CurrentTaller::class)->set($keep);
        $clienteEnKeep = Cliente::create(['nombre' => 'Cliente de prueba', 'telefono' => '3810000000']);
        Servicio::create(['nombre' => 'Cambio de aceite', 'duracion_min' => 30]);
        Configuracion::create(['nombre_negocio' => 'Taller de prueba']);
        app(CurrentTaller::class)->clear();

        app(CurrentTaller::class)->set($otro1);
        Cliente::create(['nombre' => 'Cliente de otro1', 'telefono' => '3810000001']);
        app(CurrentTaller::class)->clear();

        $this->artisan('app:reset-para-demo', ['--keep' => $keepSlug, '--force' => true])
            ->assertSuccessful();

        $this->assertDatabaseHas('talleres', ['id' => $keep->id]);
        $this->assertDatabaseMissing('talleres', ['id' => $otro1->id]);
        $this->assertDatabaseMissing('talleres', ['id' => $otro2->id]);

        // Asserts con where taller_id, no con la tabla entera: esta suite
        // corre contra la base de dev real, que puede tener otros talleres
        // con clientes/servicios propios ajenos a este test.
        $this->assertDatabaseMissing('clientes', ['id' => $clienteEnKeep->id]);
        $this->assertDatabaseMissing('clientes', ['taller_id' => $keep->id]);
        $this->assertDatabaseMissing('servicios', ['taller_id' => $keep->id]);
        $this->assertDatabaseMissing('configuraciones', ['taller_id' => $keep->id]);

        // El admin del taller que sobrevive sigue existiendo y con su membresía.
        $this->assertDatabaseHas('users', ['id' => $adminKeep->id]);
        $this->assertDatabaseHas('taller_user', ['taller_id' => $keep->id, 'user_id' => $adminKeep->id]);

        // Usuario que solo estaba en un taller borrado: desaparece del todo.
        $this->assertDatabaseMissing('users', ['id' => $userOtro1->id]);

        // Usuario con membresía en ambos: sobrevive, pero solo con la
        // membresía al taller que quedó en pie.
        $this->assertDatabaseHas('users', ['id' => $userAmbos->id]);
        $this->assertDatabaseHas('taller_user', ['taller_id' => $keep->id, 'user_id' => $userAmbos->id]);
        $this->assertDatabaseMissing('taller_user', ['taller_id' => $otro2->id]);
    }

    public function test_it_refuses_to_run_without_a_keep_option(): void
    {
        $slug = 'test-noopt-'.Str::random(8);
        Taller::create(['nombre' => 'Mi taller', 'slug' => $slug]);

        $this->artisan('app:reset-para-demo', ['--force' => true])
            ->assertFailed();

        $this->assertDatabaseHas('talleres', ['slug' => $slug]);
    }

    public function test_it_fails_for_an_unknown_slug_without_touching_anything(): void
    {
        $slug = 'test-badslug-'.Str::random(8);
        Taller::create(['nombre' => 'Mi taller', 'slug' => $slug]);

        $this->artisan('app:reset-para-demo', ['--keep' => 'no-existe-'.Str::random(8), '--force' => true])
            ->assertFailed();

        $this->assertDatabaseHas('talleres', ['slug' => $slug]);
    }
}
