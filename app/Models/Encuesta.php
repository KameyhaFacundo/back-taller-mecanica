<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTaller;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Encuesta extends Model
{
    use BelongsToTaller, HasFactory;

    protected $table = 'encuestas';

    protected $fillable = [
        'orden_id',
        'puntaje',
        'comentario',
        'fecha',
    ];

    protected $casts = [
        'puntaje' => 'integer',
        'fecha' => 'date',
    ];

    public function ordenTrabajo(): BelongsTo
    {
        return $this->belongsTo(OrdenTrabajo::class, 'orden_id');
    }
}
