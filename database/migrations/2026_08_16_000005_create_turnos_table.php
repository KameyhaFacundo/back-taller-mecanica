<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('turnos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vehiculo_id')->constrained('vehiculos')->cascadeOnDelete();
            $table->foreignId('servicio_id')->constrained('servicios')->cascadeOnDelete();
            $table->dateTime('fecha_hora')->nullable();
            $table->enum('estado', ['pendiente_asignar', 'confirmado', 'cancelado', 'completado'])
                ->default('pendiente_asignar');
            $table->enum('origen', ['auto', 'manual'])->default('manual');
            $table->timestamps();

            $table->index(['fecha_hora', 'estado']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('turnos');
    }
};
