<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private array $tablasConTaller = [
        'clientes', 'cliente_telefonos', 'cliente_emails', 'vehiculos', 'servicios',
        'marcas', 'modelos', 'proveedores', 'proveedor_telefonos', 'proveedor_emails',
        'repuestos', 'compras', 'items_compra', 'turnos', 'ordenes_trabajo',
        'items_orden', 'presupuestos', 'items_presupuesto', 'movimientos_caja',
        'encuestas', 'configuraciones',
    ];

    public function up(): void
    {
        foreach ($this->tablasConTaller as $tabla) {
            Schema::table($tabla, function (Blueprint $table) {
                $table->foreignId('taller_id')->nullable(false)->change();
            });
        }

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('role');
        });

        // Two unrelated talleres must be able to reuse the same plate/phone/brand
        // name — these were globally unique before multi-tenancy, now scoped per taller.
        Schema::table('vehiculos', function (Blueprint $table) {
            $table->dropUnique('vehiculos_patente_unique');
            $table->unique(['taller_id', 'patente']);
        });

        Schema::table('cliente_telefonos', function (Blueprint $table) {
            $table->dropUnique('cliente_telefonos_telefono_unique');
            $table->unique(['taller_id', 'telefono']);
        });

        Schema::table('marcas', function (Blueprint $table) {
            $table->dropUnique('marcas_nombre_unique');
            $table->unique(['taller_id', 'nombre']);
        });
    }

    public function down(): void
    {
        Schema::table('marcas', function (Blueprint $table) {
            $table->dropUnique(['taller_id', 'nombre']);
            $table->unique('nombre');
        });

        Schema::table('cliente_telefonos', function (Blueprint $table) {
            $table->dropUnique(['taller_id', 'telefono']);
            $table->unique('telefono');
        });

        Schema::table('vehiculos', function (Blueprint $table) {
            $table->dropUnique(['taller_id', 'patente']);
            $table->unique('patente');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('role')->default('empleado')->after('password');
        });

        foreach ($this->tablasConTaller as $tabla) {
            Schema::table($tabla, function (Blueprint $table) {
                $table->foreignId('taller_id')->nullable()->change();
            });
        }
    }
};
