<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    // Runs before taller_id becomes NOT NULL — everything that existed before
    // multi-tenancy belongs to one "legacy" taller so current users/data keep
    // working exactly as before. Uses the query builder, not Eloquent models,
    // to avoid the new tenant global scope applying mid-migration (models
    // aren't scoped/booted for it at this point in schema history yet).
    private array $tablasConTaller = [
        'clientes', 'cliente_telefonos', 'cliente_emails', 'vehiculos', 'servicios',
        'marcas', 'modelos', 'proveedores', 'proveedor_telefonos', 'proveedor_emails',
        'repuestos', 'compras', 'items_compra', 'turnos', 'ordenes_trabajo',
        'items_orden', 'presupuestos', 'items_presupuesto', 'movimientos_caja',
        'encuestas', 'configuraciones',
    ];

    public function up(): void
    {
        $nombre = DB::table('configuraciones')->value('nombre_negocio') ?: 'Mi taller';

        $tallerId = DB::table('talleres')->insertGetId([
            'nombre' => $nombre,
            'slug' => 'legacy',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        foreach ($this->tablasConTaller as $tabla) {
            DB::table($tabla)->whereNull('taller_id')->update(['taller_id' => $tallerId]);
        }

        DB::table('users')->orderBy('id')->chunk(500, function ($usuarios) use ($tallerId) {
            foreach ($usuarios as $usuario) {
                DB::table('taller_user')->insert([
                    'taller_id' => $tallerId,
                    'user_id' => $usuario->id,
                    'role' => $usuario->role ?? 'empleado',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        });
    }

    public function down(): void
    {
        DB::table('taller_user')->where('taller_id', function ($query) {
            $query->select('id')->from('talleres')->where('slug', 'legacy');
        })->delete();

        foreach ($this->tablasConTaller as $tabla) {
            DB::table($tabla)->update(['taller_id' => null]);
        }

        DB::table('talleres')->where('slug', 'legacy')->delete();
    }
};
