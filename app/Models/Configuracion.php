<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTaller;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Configuracion extends Model
{
    use BelongsToTaller;

    // El pluralizador en inglés de Eloquent convierte "configuracion" en
    // "configuracions" en vez de "configuraciones" — se fija a mano, mismo
    // problema que ya tuvieron proveedores/ordenes/presupuestos con sus rutas.
    protected $table = 'configuraciones';

    protected $fillable = [
        'nombre_negocio',
        'tipo_vehiculo',
        'direccion',
        'whatsapp',
        'whatsapp_phone_number_id',
        'dias_laborables',
        'hora_apertura',
        'hora_cierre',
    ];

    // Laravel 10 (este proyecto) solo lee casts de la propiedad $casts, no
    // del método casts() — mismo gotcha ya documentado en Taller/User.
    protected $casts = [
        'dias_laborables' => 'array',
    ];

    private const NOMBRES_DIA = ['Dom', 'Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb'];

    public function taller(): BelongsTo
    {
        return $this->belongsTo(Taller::class);
    }

    // Texto legible para la landing pública: agrupa días consecutivos
    // ("Lun a Vie") y separa los sueltos ("Lun, Mié y Vie").
    public function horarioTexto(): ?string
    {
        $dias = collect($this->dias_laborables ?? [])->map(fn ($d) => (int) $d)->unique()->sort()->values();

        if ($dias->isEmpty() || ! $this->hora_apertura || ! $this->hora_cierre) {
            return null;
        }

        $grupos = [];
        $actual = [$dias->first()];
        foreach ($dias->slice(1) as $dia) {
            if ($dia === end($actual) + 1) {
                $actual[] = $dia;
            } else {
                $grupos[] = $actual;
                $actual = [$dia];
            }
        }
        $grupos[] = $actual;

        $partes = array_map(
            fn ($g) => count($g) > 1 ? self::NOMBRES_DIA[$g[0]].' a '.self::NOMBRES_DIA[end($g)] : self::NOMBRES_DIA[$g[0]],
            $grupos
        );

        $diasTexto = count($partes) > 1
            ? implode(', ', array_slice($partes, 0, -1)).' y '.end($partes)
            : $partes[0];

        return "{$diasTexto} · {$this->hora_apertura} a {$this->hora_cierre}";
    }
}
