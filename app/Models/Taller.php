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
        'trial_termina_en',
        'suscripcion_estado',
        'mp_preapproval_id',
        'ultimo_pago_en',
        'proximo_pago_en',
    ];

    // Laravel 10 no reconoce el método `casts()` (eso es sintaxis de Laravel
    // 11) — con él, el cast se ignora en silencio y `activo` viaja como int
    // (0/1) en vez de bool, rompiendo comparaciones estrictas como
    // `taller.activo !== false` en el frontend. Debe ir como propiedad.
    protected $casts = [
        'activo' => 'boolean',
        'trial_termina_en' => 'datetime',
        'ultimo_pago_en' => 'datetime',
        'proximo_pago_en' => 'datetime',
    ];

    public function usuarios(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'taller_user')->withPivot('role')->withTimestamps();
    }

    public function suscripcionVencida(): bool
    {
        return $this->suscripcion_estado !== 'activa'
            && $this->trial_termina_en !== null
            && now()->greaterThan($this->trial_termina_en);
    }
}
