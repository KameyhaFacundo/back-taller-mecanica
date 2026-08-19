<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Configuracion extends Model
{
    // El pluralizador en inglés de Eloquent convierte "configuracion" en
    // "configuracions" en vez de "configuraciones" — se fija a mano, mismo
    // problema que ya tuvieron proveedores/ordenes/presupuestos con sus rutas.
    protected $table = 'configuraciones';

    protected $fillable = [
        'nombre_negocio',
    ];
}
