<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Query builder, not the Eloquent Cliente model — avoids depending on
        // model relations/casts that may not match this exact point in
        // migration history (same reasoning as the vehiculos backfill above).
        DB::table('clientes')->select('id', 'telefono')->whereNotNull('telefono')->orderBy('id')->chunkById(200, function ($clientes) {
            $rows = $clientes->map(fn ($cliente) => [
                'cliente_id' => $cliente->id,
                'telefono' => $cliente->telefono,
                'created_at' => now(),
                'updated_at' => now(),
            ])->all();

            if ($rows !== []) {
                DB::table('cliente_telefonos')->insert($rows);
            }
        });

        Schema::table('clientes', function (Blueprint $table) {
            $table->dropUnique(['telefono']);
            $table->dropColumn('telefono');
        });
    }

    public function down(): void
    {
        Schema::table('clientes', function (Blueprint $table) {
            $table->string('telefono')->nullable()->unique()->after('nombre');
        });

        DB::table('cliente_telefonos')->orderBy('id')->chunkById(200, function ($telefonos) {
            foreach ($telefonos as $telefono) {
                DB::table('clientes')->where('id', $telefono->cliente_id)->update(['telefono' => $telefono->telefono]);
            }
        });
    }
};
