<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Un turno puede incluir varios servicios; la duración total del bloqueo
        // es la suma de las duraciones de todos los servicios del turno.
        Schema::create('turno_servicios', function (Blueprint $table) {
            $table->id();
            $table->foreignId('turno_id')->constrained('turnos')->cascadeOnDelete();
            $table->foreignId('servicio_id')->constrained('servicios')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['turno_id', 'servicio_id']);
            $table->index('servicio_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('turno_servicios');
    }
};