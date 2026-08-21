<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('talleres', function (Blueprint $table) {
            $table->timestamp('trial_termina_en')->nullable()->after('activo');
            // 'trial': dentro de los 7 días gratis. 'activa': suscripción al
            // día vía Mercado Pago. 'vencida': pasó el trial y no pagó — se
            // bloquea el acceso al panel (ver ResolveTaller).
            $table->enum('suscripcion_estado', ['trial', 'activa', 'vencida'])->default('trial')->after('trial_termina_en');
            $table->string('mp_preapproval_id')->nullable()->after('suscripcion_estado');
            $table->timestamp('ultimo_pago_en')->nullable()->after('mp_preapproval_id');
            $table->timestamp('proximo_pago_en')->nullable()->after('ultimo_pago_en');
        });

        // Talleres que ya existían antes de esta migración: se les da el
        // mismo trial de 7 días a partir de su alta real, no desde hoy.
        DB::table('talleres')->whereNull('trial_termina_en')->update([
            'trial_termina_en' => DB::raw('DATE_ADD(created_at, INTERVAL 7 DAY)'),
        ]);
    }

    public function down(): void
    {
        Schema::table('talleres', function (Blueprint $table) {
            $table->dropColumn(['trial_termina_en', 'suscripcion_estado', 'mp_preapproval_id', 'ultimo_pago_en', 'proximo_pago_en']);
        });
    }
};
