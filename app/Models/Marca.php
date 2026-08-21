<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTaller;
use Illuminate\Database\Eloquent\Model;

class Marca extends Model
{
    use BelongsToTaller;

    protected $fillable = ['nombre'];
}