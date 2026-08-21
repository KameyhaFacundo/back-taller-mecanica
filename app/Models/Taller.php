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

    protected function casts(): array
    {
        return [
            'activo' => 'boolean',
        ];
    }

    public function usuarios(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'taller_user')->withPivot('role')->withTimestamps();
    }
}
