<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTaller;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Presupuesto extends Model
{
    use BelongsToTaller, HasFactory;

    protected $fillable = [
        'vehiculo_id',
        'cliente_id',
        'orden_id',
        'estado',
        'validez_dias',
        'notas',
    ];

    protected $casts = [
        'validez_dias' => 'integer',
    ];

    protected $appends = ['total'];

    public function vehiculo(): BelongsTo
    {
        return $this->belongsTo(Vehiculo::class);
    }

    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class);
    }

    public function orden(): BelongsTo
    {
        return $this->belongsTo(OrdenTrabajo::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(ItemPresupuesto::class);
    }

    public function getTotalAttribute(): float
    {
        return (float) $this->items->sum(fn (ItemPresupuesto $item) => $item->cantidad * $item->precio);
    }
}