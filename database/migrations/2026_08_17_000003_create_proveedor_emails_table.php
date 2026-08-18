<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('proveedor_emails', function (Blueprint $table) {
            $table->id();
            $table->foreignId('proveedor_id')->constrained('proveedores')->cascadeOnDelete();
            $table->string('email');
            $table->timestamps();
            $table->unique(['proveedor_id', 'email']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('proveedor_emails');
    }
};