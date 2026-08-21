<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('configuraciones', function (Blueprint $table) {
            // Reemplaza el horario de texto libre (nunca lo usaba nadie más
            // que la landing pública) por datos estructurados que además
            // maneja de verdad DisponibilidadService — antes el sistema de
            // turnos ignoraba lo que el taller cargaba acá y usaba un rango
            // fijo (8 a 20, lun a vie) hardcodeado en el código.
            $table->json('dias_laborables')->nullable()->after('direccion');
            $table->string('hora_apertura', 5)->nullable()->after('dias_laborables');
            $table->string('hora_cierre', 5)->nullable()->after('hora_apertura');
        });

        // Mismo comportamiento que el hardcodeado que reemplazan (lun a vie,
        // 8 a 20) para las filas ya existentes — ningún taller cambia de
        // golpe. Sin default a nivel de columna a propósito: JSON con
        // DEFAULT no es portable entre versiones de MySQL.
        DB::table('configuraciones')->whereNull('dias_laborables')->update([
            'dias_laborables' => json_encode([1, 2, 3, 4, 5]),
            'hora_apertura' => '08:00',
            'hora_cierre' => '20:00',
        ]);

        Schema::table('configuraciones', function (Blueprint $table) {
            $table->dropColumn('horario');
        });
    }

    public function down(): void
    {
        Schema::table('configuraciones', function (Blueprint $table) {
            $table->string('horario')->nullable();
            $table->dropColumn(['dias_laborables', 'hora_apertura', 'hora_cierre']);
        });
    }
};
