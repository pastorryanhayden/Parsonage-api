<?php

namespace App\Models;

use App\Models\Concerns\BelongsToHousehold;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MealPlanEntry extends Model
{
    use BelongsToHousehold;

    protected $fillable = ['household_id', 'date', 'meal', 'recipe_id', 'text', 'servings'];

    protected function casts(): array
    {
        return [
            'date' => 'date:Y-m-d',
            'servings' => 'integer',
        ];
    }

    public function recipe(): BelongsTo
    {
        return $this->belongsTo(Recipe::class);
    }
}
