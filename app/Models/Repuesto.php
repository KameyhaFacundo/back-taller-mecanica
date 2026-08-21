<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTaller;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Repuesto extends Model
{
    use BelongsToTaller;
    use HasFactory;
    use SoftDeletes;

    protected $table = 'repuestos';

    protected $fillable = [
        'proveedor_id',
        'nombre',
        'stock_actual',
        'stock_minimo',
        'precio_costo',
        'precio_venta',
    ];

    protected $casts = [
        'stock_actual' => 'integer',
        'stock_minimo' => 'integer',
        'precio_costo' => 'decimal:2',
        'precio_venta' => 'decimal:2',
    ];

    public function proveedor(): BelongsTo
    {
        return $this->belongsTo(Proveedor::class, 'proveedor_id');
    }

    public function itemsOrden(): HasMany
    {
        return $this->hasMany(ItemOrden::class, 'repuesto_id');
    }
}
