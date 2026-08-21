<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('proveedor_telefonos', function (Blueprint $table) {
            $table->foreignId('taller_id')->nullable()->after('id')
                ->constrained('talleres')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('proveedor_telefonos', function (Blueprint $table) {
            $table->dropConstrainedForeignId('taller_id');
        });
    }
};
