<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::rename('pagos', 'movimientos_caja');

        Schema::table('movimientos_caja', function (Blueprint $table) {
            $table->enum('tipo', ['ingreso', 'egreso'])->default('ingreso')->after('id')->index();
            $table->foreignId('proveedor_id')->nullable()->after('orden_id')
                ->constrained('proveedores')->nullOnDelete();
            $table->foreignId('compra_id')->nullable()->after('proveedor_id')
                ->constrained('compras')->nullOnDelete();
            $table->string('descripcion')->nullable()->after('referencia');
        });

        // Existing rows are all customer payments (income); backfill explicitly
        // even though the column default already covers it, for clarity.
        DB::table('movimientos_caja')->update(['tipo' => 'ingreso']);

        Schema::table('movimientos_caja', function (Blueprint $table) {
            $table->foreignId('orden_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('movimientos_caja', function (Blueprint $table) {
            $table->dropConstrainedForeignId('proveedor_id');
            $table->dropConstrainedForeignId('compra_id');
            $table->dropColumn(['tipo', 'descripcion']);
        });

        Schema::rename('movimientos_caja', 'pagos');
    }
};
