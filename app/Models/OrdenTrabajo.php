<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTaller;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class OrdenTrabajo extends Model
{
    use BelongsToTaller, HasFactory;

    protected $table = 'ordenes_trabajo';

    protected $fillable = [
        'turno_id',
        'vehiculo_id',
        'cliente_id',
        'asignado_a',
        'estado',
        'fecha_inicio',
        'fecha_fin',
    ];

    protected $casts = [
        'fecha_inicio' => 'datetime',
        'fecha_fin' => 'datetime',
    ];

    protected $appends = [
        'total',
        'total_pagado',
        'saldo_pendiente',
    ];

    public function turno(): BelongsTo
    {
        return $this->belongsTo(Turno::class, 'turno_id');
    }

    public function vehiculo(): BelongsTo
    {
        return $this->belongsTo(Vehiculo::class, 'vehiculo_id');
    }

    /**
     * Snapshot of who owned the vehiculo when this order was created — not the
     * vehiculo's current owner, which can change later on a resale.
     */
    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class, 'cliente_id');
    }

    public function asignado(): BelongsTo
    {
        return $this->belongsTo(User::class, 'asignado_a');
    }

    public function items(): HasMany
    {
        return $this->hasMany(ItemOrden::class, 'orden_id');
    }

    /**
     * Customer payments (ingresos) tied to this order. Scoped to tipo=ingreso
     * defensively — egresos never have an orden_id in practice, but this
     * keeps the relation correct even if that ever changes.
     */
    public function pagos(): HasMany
    {
        return $this->hasMany(MovimientoCaja::class, 'orden_id')->where('tipo', 'ingreso');
    }

    public function encuesta(): HasOne
    {
        return $this->hasOne(Encuesta::class, 'orden_id');
    }

    public function getTotalAttribute(): float
    {
        return (float) $this->items->sum(fn (ItemOrden $item) => $item->cantidad * $item->precio);
    }

    public function getTotalPagadoAttribute(): float
    {
        return (float) $this->pagos->sum('monto');
    }

    public function getSaldoPendienteAttribute(): float
    {
        return round($this->total - $this->total_pagado, 2);
    }
}
