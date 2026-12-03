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

    /**
     * A planned meal in words, from its API shape: "Tacos", "Leftovers",
     * "eating out" or "eating out: Christmas party".
     *
     * @param  array<string, mixed>  $meal  as MealPlanEntryResource gives it
     */
    public static function describe(array $meal): ?string
    {
        if (($meal['kind'] ?? self::KIND_MEAL) === self::KIND_OUT) {
            return 'eating out'.($meal['text'] ? ': '.$meal['text'] : '');
        }

        return $meal['recipe']['name'] ?? $meal['text'];
    }

    public function recipe(): BelongsTo
    {
        return $this->belongsTo(Recipe::class);
    }
}
