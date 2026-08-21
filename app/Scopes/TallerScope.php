<?php

namespace App\Scopes;

use App\Exceptions\TenantContextMissingException;
use App\Support\CurrentTaller;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

class TallerScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $tallerId = app(CurrentTaller::class)->id();

        if ($tallerId === null) {
            throw new TenantContextMissingException(
                'No hay un taller activo para consultar '.$model::class.'.'
            );
        }

        $builder->where($model->getTable().'.taller_id', $tallerId);
    }
}
