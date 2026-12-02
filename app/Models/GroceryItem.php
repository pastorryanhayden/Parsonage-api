<?php

namespace App\Models;

use App\Models\Concerns\BelongsToHousehold;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GroceryItem extends Model
{
    use BelongsToHousehold;

    protected $fillable = ['household_id', 'name', 'default_store_id', 'section_id', 'is_staple', 'aliases'];

    protected function casts(): array
    {
        return [
            'is_staple' => 'boolean',
            'aliases' => 'array',
        ];
    }

    public function defaultStore(): BelongsTo
    {
        return $this->belongsTo(Store::class, 'default_store_id');
    }

    public function section(): BelongsTo
    {
        return $this->belongsTo(Section::class);
    }

    /** Typeahead: "chee" finds "Shredded cheese", by name or alias. */
    public function scopeMatching(Builder $query, string $term): Builder
    {
        $like = '%'.mb_strtolower(trim($term)).'%';

        return $query->where(fn (Builder $q) => $q
            ->whereRaw('lower(name) like ?', [$like])
            ->orWhereRaw('lower(aliases) like ?', [$like]));
    }
}
