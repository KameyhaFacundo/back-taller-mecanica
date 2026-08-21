<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('configuraciones', function (Blueprint $table) {
            // El ID interno de Meta para el número de WhatsApp Business del taller
            // (distinto de la columna "whatsapp", que es el número visible para
            // mostrar/armar links wa.me) — se usa para rutear cada mensaje entrante
            // del webhook al taller dueño de ese número, y para responder desde ahí.
            $table->string('whatsapp_phone_number_id')->nullable()->unique()->after('whatsapp');
        });
    }

    public function down(): void
    {
        Schema::table('configuraciones', function (Blueprint $table) {
            $table->dropColumn('whatsapp_phone_number_id');
        });
    }
};
