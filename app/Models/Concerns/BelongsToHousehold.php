<?php

namespace App\Models\Concerns;

use App\Models\Household;
use App\Support\CurrentHousehold;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Scopes every query to the current household and fills household_id
 * on create, so one family never sees another's data.
 */
trait BelongsToHousehold
{
    public static function bootBelongsToHousehold(): void
    {
        static::addGlobalScope('household', function (Builder $query) {
            $current = app(CurrentHousehold::class);

            if ($current->isSet()) {
                $query->where($query->qualifyColumn('household_id'), $current->id());
            }
        });

        static::creating(function ($model) {
            if (! $model->household_id) {
                $model->household_id = app(CurrentHousehold::class)->id();
            }
        });
    }

    public function household(): BelongsTo
    {
        return $this->belongsTo(Household::class);
    }
}
