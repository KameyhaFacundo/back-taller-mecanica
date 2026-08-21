<?php

namespace App\Models\Concerns;

use App\Scopes\TallerScope;
use App\Support\CurrentTaller;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

trait BelongsToTaller
{
    protected static function bootBelongsToTaller(): void
    {
        static::addGlobalScope(new TallerScope());

        static::creating(function (Model $model) {
            if ($model->taller_id === null) {
                $model->taller_id = app(CurrentTaller::class)->id();
            }
        });
    }

    public function scopeWithoutTaller(Builder $query): Builder
    {
        return $query->withoutGlobalScope(TallerScope::class);
    }
}
