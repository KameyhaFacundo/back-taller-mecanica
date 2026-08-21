<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTaller;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Compra extends Model
{
    use BelongsToTaller, HasFactory;

    protected $table = 'compras';

    protected $appends = ['total_items'];

    protected $fillable = [
        'proveedor_id',
        'fecha',
        'importe',
        'estado_pago',
    ];

    protected $casts = [
        'fecha' => 'date',
        'importe' => 'decimal:2',
    ];

    public function proveedor(): BelongsTo
    {
        return $this->belongsTo(Proveedor::class, 'proveedor_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(ItemCompra::class, 'compra_id');
    }

    public function getTotalItemsAttribute(): float
    {
        return (float) $this->items->sum(fn ($item) => (float) $item->precio * (int) $item->cantidad);
    }

    /**
     * Compras stays the source of truth for purchase line-items/stock; this
     * keeps its cash effect mirrored in the unified movimientos_caja ledger
     * automatically, so no controller has to remember to do it by hand.
     */
    protected static function booted(): void
    {
        static::saved(function (Compra $compra) {
            if ($compra->estado_pago === 'pagado') {
                MovimientoCaja::updateOrCreate(
                    ['compra_id' => $compra->id],
                    [
                        'tipo' => 'egreso',
                        'proveedor_id' => $compra->proveedor_id,
                        'monto' => $compra->importe,
                        'fecha' => $compra->fecha,
                        'descripcion' => "Compra #{$compra->id}",
                    ]
                );
            } else {
                MovimientoCaja::where('compra_id', $compra->id)->delete();
            }
        });

        static::deleted(function (Compra $compra) {
            MovimientoCaja::where('compra_id', $compra->id)->delete();
        });
    }
}
