<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTaller;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Turno extends Model
{
    use BelongsToTaller, HasFactory;

    protected $table = 'turnos';

    protected $fillable = [
        'vehiculo_id',
        'cliente_id',
        'servicio_id',
        'fecha_hora',
        'estado',
        'origen',
    ];

    protected $casts = [
        'fecha_hora' => 'datetime',
    ];

    public function vehiculo(): BelongsTo
    {
        return $this->belongsTo(Vehiculo::class, 'vehiculo_id');
    }

    /**
     * Snapshot of who owned the vehiculo when this turno was created — not the
     * vehiculo's current owner, which can change later on a resale.
     */
    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class, 'cliente_id');
    }

    public function servicio(): BelongsTo
    {
        return $this->belongsTo(Servicio::class, 'servicio_id');
    }

    /**
     * Todos los servicios del turno (puede haber varios). El servicio principal
     * (servicio_id) también figura en la pivot: la duración total del turno es
     * la suma de las duraciones de esta colección.
     */
    public function servicios(): BelongsToMany
    {
        return $this->belongsToMany(Servicio::class, 'turno_servicios');
    }

    /** Duración total en minutos = suma de las duraciones de sus servicios. */
    public function getDuracionTotalAttribute(): int
    {
        if ($this->relationLoaded('servicios') && $this->servicios->isNotEmpty()) {
            return max(1, (int) $this->servicios->sum('duracion_min'));
        }

        return max(1, (int) ($this->servicio?->duracion_min ?? 60));
    }

    public function ordenTrabajo(): HasOne
    {
        return $this->hasOne(OrdenTrabajo::class, 'turno_id');
    }
}
