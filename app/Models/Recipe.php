<?php

namespace App\Models;

use App\Models\Concerns\BelongsToHousehold;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Recipe extends Model
{
    use BelongsToHousehold;

    protected $fillable = ['household_id', 'name', 'kind', 'servings', 'source_url', 'notes', 'tags'];

    protected function casts(): array
    {
        return [
            'servings' => 'integer',
            'tags' => 'array',
        ];
    }

    public function ingredients(): HasMany
    {
        return $this->hasMany(RecipeIngredient::class)->orderBy('sort')->orderBy('id');
    }
}
