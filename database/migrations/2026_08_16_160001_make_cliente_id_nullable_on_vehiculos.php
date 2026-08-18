<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Vehicles are a catalog first — the client-owner gets assigned from
        // the Clientes screen, so a vehicle can exist without an owner yet.
        Schema::table('vehiculos', function (Blueprint $table) {
            $table->foreignId('cliente_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('vehiculos', function (Blueprint $table) {
            $table->foreignId('cliente_id')->nullable(false)->change();
        });
    }
};