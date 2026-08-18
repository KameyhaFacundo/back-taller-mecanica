<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('proveedor_telefonos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('proveedor_id')->constrained('proveedores')->cascadeOnDelete();
            $table->string('telefono');
            $table->timestamps();
            $table->unique(['proveedor_id', 'telefono']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('proveedor_telefonos');
    }
};