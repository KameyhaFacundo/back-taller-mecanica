<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Servicio extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'servicios';

    protected $fillable = [
        'nombre',
        'duracion_min',
        'autogestionable',
        'precio_base',
    ];

    protected $casts = [
        'duracion_min' => 'integer',
        'autogestionable' => 'boolean',
        'precio_base' => 'decimal:2',
    ];

    public function turnos(): HasMany
    {
        return $this->hasMany(Turno::class, 'servicio_id');
    }
}
