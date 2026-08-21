<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTaller;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Cliente extends Model
{
    use BelongsToTaller, HasFactory, SoftDeletes;

    protected $fillable = [
        'nombre',
    ];

    // Deuda total del cliente (suma de saldos de todas sus órdenes). Se carga
    // en el listado con una subquery SQL y en el detalle se setea desde las
    // órdenes ya eager-loadadas; nunca se calcula acá para no sumar queries.
    protected $appends = [
        'saldo_total',
    ];

    public function getSaldoTotalAttribute(): float
    {
        return round((float) ($this->attributes['saldo_total'] ?? 0), 2);
    }

    public function vehiculos(): BelongsToMany
    {
        return $this->belongsToMany(Vehiculo::class, 'cliente_vehiculo')->withPivot('alias')->withTimestamps();
    }

    public function telefonos(): HasMany
    {
        return $this->hasMany(ClienteTelefono::class)->orderBy('id');
    }

    public function emails(): HasMany
    {
        return $this->hasMany(ClienteEmail::class)->orderBy('id');
    }

    // The first phone registered acts as the "main" one for the WhatsApp
    // button and bot lookups — no separate principal flag to keep in sync.
    public function telefonoPrincipal(): ?string
    {
        return $this->telefonos->first()?->telefono;
    }
}
