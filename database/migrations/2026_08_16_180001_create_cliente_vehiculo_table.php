<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cliente_vehiculo', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cliente_id')->constrained('clientes')->cascadeOnDelete();
            $table->foreignId('vehiculo_id')->constrained('vehiculos')->cascadeOnDelete();
            $table->string('alias')->nullable();
            $table->timestamps();
            $table->unique(['cliente_id', 'vehiculo_id']);
        });

        // Backfill: the current single-owner column becomes the pivot's
        // initial row, so every existing cliente→vehiculo link is preserved.
        DB::table('cliente_vehiculo')->insert(
            DB::table('vehiculos')
                ->whereNotNull('cliente_id')
                ->select('cliente_id', 'id as vehiculo_id')
                ->addSelect(DB::raw('NOW() as created_at, NOW() as updated_at'))
                ->get()
                ->map(fn ($row) => (array) $row)
                ->all()
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('cliente_vehiculo');
    }
};