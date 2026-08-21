<?php

namespace Tests\Feature;

use App\Models\Configuracion;
use App\Models\Servicio;
use App\Models\Turno;
use App\Models\Vehiculo;
use App\Services\DisponibilidadService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DisponibilidadServiceTest extends TestCase
{
    use RefreshDatabase;

    // Próximo lunes: siempre un día laborable de sobra en cualquier huso, sin
    // depender de qué día sea "hoy" quien corre el test.
    private function proximoLunes(): Carbon
    {
        return Carbon::now()->next(Carbon::MONDAY)->startOfDay();
    }

    public function test_sin_configuracion_usa_el_horario_por_defecto_lun_a_vie_8_a_20(): void
    {
        $this->bindTaller();
        $lunes = $this->proximoLunes();

        $huecos = app(DisponibilidadService::class)->huecosLibres(60, $lunes->toDateString());

        $this->assertNotEmpty($huecos);
        $this->assertSame('08:00', $huecos[0]->format('H:i'));
        $this->assertSame('19:00', end($huecos)->format('H:i'));
    }

    public function test_domingo_no_tiene_huecos_por_defecto(): void
    {
        $this->bindTaller();
        $domingo = $this->proximoLunes()->subDay();

        $huecos = app(DisponibilidadService::class)->huecosLibres(60, $domingo->toDateString());

        $this->assertEmpty($huecos);
    }

    public function test_respeta_dias_y_horario_configurados_por_el_taller(): void
    {
        $taller = $this->bindTaller();
        Configuracion::create([
            'taller_id' => $taller->id,
            'nombre_negocio' => 'Taller de prueba',
            'dias_laborables' => [1, 3, 5],
            'hora_apertura' => '09:00',
            'hora_cierre' => '13:00',
        ]);

        $lunes = $this->proximoLunes();
        $martes = $lunes->copy()->addDay();

        $huecosLunes = app(DisponibilidadService::class)->huecosLibres(60, $lunes->toDateString());
        $huecosMartes = app(DisponibilidadService::class)->huecosLibres(60, $martes->toDateString());

        $this->assertNotEmpty($huecosLunes);
        $this->assertSame('09:00', $huecosLunes[0]->format('H:i'));
        $this->assertSame('12:00', end($huecosLunes)->format('H:i'));
        // Martes no está en dias_laborables aunque sea día de semana.
        $this->assertEmpty($huecosMartes);
    }

    public function test_estaOcupado_rechaza_un_horario_fuera_del_rango_configurado(): void
    {
        $taller = $this->bindTaller();
        Configuracion::create([
            'taller_id' => $taller->id,
            'nombre_negocio' => 'Taller de prueba',
            'dias_laborables' => [1, 2, 3, 4, 5],
            'hora_apertura' => '09:00',
            'hora_cierre' => '13:00',
        ]);

        $service = app(DisponibilidadService::class);
        $lunes = $this->proximoLunes();

        // 18hs cae fuera de 09-13: debe reportarse como no disponible aunque
        // no haya ningún turno cargado.
        $this->assertTrue($service->estaOcupado(60, $lunes->copy()->setTime(18, 0)));
        $this->assertFalse($service->estaOcupado(60, $lunes->copy()->setTime(10, 0)));
    }

    public function test_un_turno_existente_sigue_bloqueando_su_horario_con_config_personalizada(): void
    {
        $taller = $this->bindTaller();
        Configuracion::create([
            'taller_id' => $taller->id,
            'nombre_negocio' => 'Taller de prueba',
            'dias_laborables' => [1, 2, 3, 4, 5],
            'hora_apertura' => '09:00',
            'hora_cierre' => '18:00',
        ]);

        $servicio = Servicio::create(['nombre' => 'Cambio de aceite', 'duracion_min' => 60]);
        $vehiculo = Vehiculo::create(['marca' => 'Ford', 'modelo' => 'Fiesta', 'patente' => 'AB123CD']);
        $lunes = $this->proximoLunes();

        Turno::create([
            'vehiculo_id' => $vehiculo->id,
            'servicio_id' => $servicio->id,
            'fecha_hora' => $lunes->copy()->setTime(10, 0),
            'estado' => 'confirmado',
        ]);

        $huecos = app(DisponibilidadService::class)->huecosLibres(60, $lunes->toDateString());
        $horarios = array_map(fn ($h) => $h->format('H:i'), $huecos);

        $this->assertNotContains('10:00', $horarios);
        $this->assertContains('09:00', $horarios);
        $this->assertContains('11:00', $horarios);
    }
}
