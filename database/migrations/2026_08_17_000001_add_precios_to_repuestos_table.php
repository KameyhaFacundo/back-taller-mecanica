<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('repuestos', function (Blueprint $table) {
            $table->decimal('precio_costo', 10, 2)->nullable()->after('stock_minimo');
            $table->decimal('precio_venta', 10, 2)->nullable()->after('precio_costo');
        });
    }

    public function down(): void
    {
        Schema::table('repuestos', function (Blueprint $table) {
            $table->dropColumn(['precio_costo', 'precio_venta']);
        });
    }
};