<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Taller extends Model
{
    use HasFactory;

    // El pluralizador en inglés de Eloquent convierte "taller" en "tallers" en
    // vez de "talleres" — mismo problema ya visto en proveedores/configuraciones.
    protected $table = 'talleres';

    protected $fillable = [
        'nombre',
        'slug',
        'activo',
    ];

    // Laravel 10 no reconoce el método `casts()` (eso es sintaxis de Laravel
    // 11) — con él, el cast se ignora en silencio y `activo` viaja como int
    // (0/1) en vez de bool, rompiendo comparaciones estrictas como
    // `taller.activo !== false` en el frontend. Debe ir como propiedad.
    protected $casts = [
        'activo' => 'boolean',
    ];

    public function usuarios(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'taller_user')->withPivot('role')->withTimestamps();
    }
}
