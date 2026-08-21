<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTaller;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Proveedor extends Model
{
    use BelongsToTaller, HasFactory, SoftDeletes;

    protected $table = 'proveedores';

    protected $fillable = [
        'nombre',
        'codigo',
        'domicilio',
        'cuit',
    ];

    public function telefonos(): HasMany
    {
        return $this->hasMany(ProveedorTelefono::class)->orderBy('id');
    }

    public function emails(): HasMany
    {
        return $this->hasMany(ProveedorEmail::class)->orderBy('id');
    }

    public function repuestos(): HasMany
    {
        return $this->hasMany(Repuesto::class, 'proveedor_id');
    }

    public function compras(): HasMany
    {
        return $this->hasMany(Compra::class, 'proveedor_id');
    }
}
