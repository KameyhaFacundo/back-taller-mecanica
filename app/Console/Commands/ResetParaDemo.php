<?php

namespace App\Console\Commands;

use App\Models\Cliente;
use App\Models\ClienteEmail;
use App\Models\ClienteTelefono;
use App\Models\Compra;
use App\Models\Configuracion;
use App\Models\Encuesta;
use App\Models\ItemCompra;
use App\Models\ItemOrden;
use App\Models\ItemPresupuesto;
use App\Models\Marca;
use App\Models\Modelo;
use App\Models\MovimientoCaja;
use App\Models\OrdenTrabajo;
use App\Models\Presupuesto;
use App\Models\Proveedor;
use App\Models\ProveedorEmail;
use App\Models\ProveedorTelefono;
use App\Models\Repuesto;
use App\Models\Servicio;
use App\Models\Taller;
use App\Models\Turno;
use App\Models\User;
use App\Models\Vehiculo;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;

// Un solo uso: dejar la base lista para que el dueño pruebe el sistema desde
// cero antes de ofrecerlo a un cliente real. Borra TODOS los talleres salvo
// el indicado, y vacía por completo los datos de negocio del que queda —
// el taller y su membresía admin sobreviven, todo lo demás no.
class ResetParaDemo extends Command
{
    protected $signature = 'app:reset-para-demo {--keep= : Slug del taller que sobrevive} {--force : Ejecuta sin confirmación interactiva}';

    protected $description = 'Borra todos los talleres salvo uno y vacía sus datos de negocio (IRREVERSIBLE)';

    // Modelos taller-scoped a vaciar para el taller que sobrevive. El orden
    // no importa: FOREIGN_KEY_CHECKS queda desactivado durante el borrado.
    private const MODELOS_A_VACIAR = [
        ItemOrden::class,
        ItemPresupuesto::class,
        ItemCompra::class,
        OrdenTrabajo::class,
        Presupuesto::class,
        Compra::class,
        Turno::class,
        MovimientoCaja::class,
        Encuesta::class,
        ClienteTelefono::class,
        ClienteEmail::class,
        Cliente::class,
        Vehiculo::class,
        ProveedorTelefono::class,
        ProveedorEmail::class,
        Proveedor::class,
        Repuesto::class,
        Servicio::class,
        Marca::class,
        Modelo::class,
        Configuracion::class,
    ];

    public function handle(): int
    {
        $slug = $this->option('keep');

        if (! $slug) {
            $this->error('Falta --keep=<slug> con el taller que sobrevive.');

            return self::FAILURE;
        }

        $taller = Taller::where('slug', $slug)->first();

        if (! $taller) {
            $this->error("No existe ningún taller con slug '{$slug}'.");

            return self::FAILURE;
        }

        $otros = Taller::where('id', '!=', $taller->id)->get();

        $this->warn("Se va a BORRAR PERMANENTEMENTE:");
        $this->line('  - '.$otros->count()." taller(es) completo(s): ".$otros->pluck('nombre')->implode(', '));
        $this->line("  - Todos los datos de negocio de '{$taller->nombre}' (clientes, vehículos, turnos, órdenes, presupuestos, compras, caja, catálogo)");
        $this->line("  - Se conserva: el taller '{$taller->nombre}' y sus usuarios con membresía activa");

        if (! $this->option('force') && ! $this->confirm('¿Confirmás que querés continuar?')) {
            $this->info('Cancelado, no se borró nada.');

            return self::SUCCESS;
        }

        DB::transaction(function () use ($taller, $otros) {
            // Con FK checks activos: cada delete dispara el cascadeOnDelete
            // que ya tienen las migraciones de taller_id, así que se lleva
            // puesto absolutamente todo lo del taller sin tocar cada tabla.
            foreach ($otros as $otro) {
                $otro->delete();
            }

            // Acá sí se desactivan: son borrados manuales tabla por tabla
            // (el taller que sobrevive no se borra, no hay cascade posible),
            // y con 21 tablas interdependientes no vale la pena resolver el
            // orden exacto de FKs a mano.
            DB::statement('SET FOREIGN_KEY_CHECKS=0');

            foreach (self::MODELOS_A_VACIAR as $modelo) {
                $query = $modelo::withoutTaller()->where('taller_id', $taller->id);

                // Cliente/Proveedor/Repuesto/Servicio/Vehiculo usan
                // SoftDeletes: un ->delete() normal solo pone deleted_at, la
                // fila sigue ahí (y sigue chocando con los unique de
                // taller_id+patente/nombre/etc). Acá se busca borrado real.
                if (in_array(SoftDeletes::class, class_uses_recursive($modelo), true)) {
                    $query->withTrashed()->forceDelete();
                } else {
                    $query->delete();
                }
            }

            User::whereDoesntHave('talleres')->delete();

            DB::statement('SET FOREIGN_KEY_CHECKS=1');
        });

        $this->info("Listo. Queda solo '{$taller->nombre}' ({$taller->slug}), vacío.");

        return self::SUCCESS;
    }
}
