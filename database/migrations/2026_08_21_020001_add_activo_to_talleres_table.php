<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('talleres', function (Blueprint $table) {
            // Permite suspender un taller por falta de pago u otro motivo.
            // Los talleres inactivos no pueden iniciar sesión ni mostrar su
            // página pública.
            $table->boolean('activo')->default(true)->after('slug');
        });
    }

    public function down(): void
    {
        Schema::table('talleres', function (Blueprint $table) {
            $table->dropColumn('activo');
        });
    }
};
