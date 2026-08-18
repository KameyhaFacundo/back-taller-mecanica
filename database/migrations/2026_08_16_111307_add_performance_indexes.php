<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Plain status indexes: the existing composite indexes are led by
        // vehiculo_id/fecha_hora, so they don't help the plain status-only
        // count queries the dashboard runs on every load.
        Schema::table('ordenes_trabajo', function (Blueprint $table) {
            $table->index('estado');
        });

        Schema::table('turnos', function (Blueprint $table) {
            $table->index('estado');
        });

        // Search/sort columns used by list endpoints (orderBy + LIKE search).
        Schema::table('clientes', function (Blueprint $table) {
            $table->index('nombre');
        });

        Schema::table('proveedores', function (Blueprint $table) {
            $table->index('nombre');
        });

        Schema::table('repuestos', function (Blueprint $table) {
            $table->index('nombre');
        });

        Schema::table('servicios', function (Blueprint $table) {
            $table->index('nombre');
        });

        Schema::table('vehiculos', function (Blueprint $table) {
            $table->index('marca');
            $table->index('modelo');
        });
    }

    public function down(): void
    {
        Schema::table('ordenes_trabajo', fn (Blueprint $table) => $table->dropIndex(['estado']));
        Schema::table('turnos', fn (Blueprint $table) => $table->dropIndex(['estado']));
        Schema::table('clientes', fn (Blueprint $table) => $table->dropIndex(['nombre']));
        Schema::table('proveedores', fn (Blueprint $table) => $table->dropIndex(['nombre']));
        Schema::table('repuestos', fn (Blueprint $table) => $table->dropIndex(['nombre']));
        Schema::table('servicios', fn (Blueprint $table) => $table->dropIndex(['nombre']));
        Schema::table('vehiculos', function (Blueprint $table) {
            $table->dropIndex(['marca']);
            $table->dropIndex(['modelo']);
        });
    }
};
