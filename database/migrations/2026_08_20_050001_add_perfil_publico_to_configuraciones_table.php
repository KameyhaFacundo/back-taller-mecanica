<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('configuraciones', function (Blueprint $table) {
            $table->string('tipo_vehiculo')->nullable()->after('nombre_negocio');
            $table->string('direccion')->nullable();
            $table->string('whatsapp')->nullable();
            $table->string('horario')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('configuraciones', function (Blueprint $table) {
            $table->dropColumn(['tipo_vehiculo', 'direccion', 'whatsapp', 'horario']);
        });
    }
};
