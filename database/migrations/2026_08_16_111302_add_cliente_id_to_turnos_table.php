<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('turnos', function (Blueprint $table) {
            $table->foreignId('cliente_id')->nullable()->after('vehiculo_id')
                ->constrained('clientes')->nullOnDelete();
        });

        // Portable across MySQL/SQLite; query builder (not the Eloquent
        // model) so this doesn't depend on Vehiculo's SoftDeletes global
        // scope, which a later migration adds — see the twin migration on
        // ordenes_trabajo for the full explanation.
        DB::table('vehiculos')->select('id', 'cliente_id')->orderBy('id')->chunk(500, function ($vehiculos) {
            foreach ($vehiculos as $vehiculo) {
                DB::table('turnos')
                    ->where('vehiculo_id', $vehiculo->id)
                    ->whereNull('cliente_id')
                    ->update(['cliente_id' => $vehiculo->cliente_id]);
            }
        });
    }

    public function down(): void
    {
        Schema::table('turnos', function (Blueprint $table) {
            $table->dropConstrainedForeignId('cliente_id');
        });
    }
};
