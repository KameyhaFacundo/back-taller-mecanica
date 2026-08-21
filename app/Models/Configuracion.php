<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTaller;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Configuracion extends Model
{
    use BelongsToTaller;

    // El pluralizador en inglés de Eloquent convierte "configuracion" en
    // "configuracions" en vez de "configuraciones" — se fija a mano, mismo
    // problema que ya tuvieron proveedores/ordenes/presupuestos con sus rutas.
    protected $table = 'configuraciones';

    protected $fillable = [
        'nombre_negocio',
        'tipo_vehiculo',
        'direccion',
        'whatsapp',
        'whatsapp_phone_number_id',
        'horario',
    ];

    public function taller(): BelongsTo
    {
        return $this->belongsTo(Taller::class);
    }
}
