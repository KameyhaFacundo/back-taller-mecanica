<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Migrate the old single `telefono` column into proveedor_telefonos
        // before dropping it — the frontend now manages a list of phones.
        DB::table('proveedores')->select('id', 'telefono')->whereNotNull('telefono')->orderBy('id')->chunkById(200, function ($proveedores) {
            $rows = $proveedores->map(fn ($proveedor) => [
                'proveedor_id' => $proveedor->id,
                'telefono' => $proveedor->telefono,
                'created_at' => now(),
                'updated_at' => now(),
            ])->all();

            if ($rows !== []) {
                DB::table('proveedor_telefonos')->insert($rows);
            }
        });

        Schema::table('proveedores', function (Blueprint $table) {
            $table->dropColumn('telefono');
            $table->string('codigo')->nullable()->after('nombre');
            $table->string('domicilio')->nullable()->after('codigo');
            $table->string('cuit')->nullable()->after('domicilio');
        });
    }

    public function down(): void
    {
        Schema::table('proveedores', function (Blueprint $table) {
            $table->dropColumn(['codigo', 'domicilio', 'cuit']);
            $table->string('telefono')->nullable()->after('nombre');
        });

        DB::table('proveedor_telefonos')->orderBy('id')->chunkById(200, function ($telefonos) {
            foreach ($telefonos as $telefono) {
                DB::table('proveedores')->where('id', $telefono->proveedor_id)->update(['telefono' => $telefono->telefono]);
            }
        });
    }
};