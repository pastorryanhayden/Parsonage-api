<?php

namespace App\Models;

use App\Models\Concerns\BelongsToHousehold;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MealPlanEntry extends Model
{
    use BelongsToHousehold;

    /** A recipe or free text like "leftovers". */
    public const KIND_MEAL = 'meal';

    /** No meal at home: a party, a game, eating out. Build my list skips it. */
    public const KIND_OUT = 'out';

    protected $fillable = ['household_id', 'date', 'meal', 'kind', 'recipe_id', 'text', 'servings'];

    protected $attributes = ['kind' => self::KIND_MEAL];

    protected function casts(): array
    {
        return [
            'date' => 'date:Y-m-d',
            'servings' => 'integer',
        ];
    }

    public function isOut(): bool
    {
        return $this->kind === self::KIND_OUT;
    }

    public function recipe(): BelongsTo
    {
        return $this->belongsTo(Recipe::class);
    }
}
