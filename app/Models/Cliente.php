<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Cliente extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'nombre',
    ];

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
