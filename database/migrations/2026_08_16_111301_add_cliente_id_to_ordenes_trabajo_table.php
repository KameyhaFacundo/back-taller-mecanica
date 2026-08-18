<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ordenes_trabajo', function (Blueprint $table) {
            $table->foreignId('cliente_id')->nullable()->after('vehiculo_id')
                ->constrained('clientes')->nullOnDelete();
        });

        // Snapshot the current owner onto existing rows so historical orders
        // stay attributed to whoever owned the vehicle when the order was made,
        // even if the vehicle is reassigned to a different client later on.
        // Portable across MySQL/SQLite (no raw dialect-specific UPDATE...JOIN).
        // Uses the query builder, not the Eloquent model — a later migration
        // adds SoftDeletes to Vehiculo, and querying via the model here would
        // apply that global scope (and reference deleted_at) before this
        // migration's point in schema history even sees that column exist.
        DB::table('vehiculos')->select('id', 'cliente_id')->orderBy('id')->chunk(500, function ($vehiculos) {
            foreach ($vehiculos as $vehiculo) {
                DB::table('ordenes_trabajo')
                    ->where('vehiculo_id', $vehiculo->id)
                    ->whereNull('cliente_id')
                    ->update(['cliente_id' => $vehiculo->cliente_id]);
            }
        });
    }

    public function down(): void
    {
        Schema::table('ordenes_trabajo', function (Blueprint $table) {
            $table->dropConstrainedForeignId('cliente_id');
        });
    }
};
