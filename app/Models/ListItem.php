<?php

namespace App\Models;

use App\Models\Concerns\BelongsToHousehold;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class ListItem extends Model
{
    use BelongsToHousehold;

    public const STATUSES = ['needed', 'pantry_check', 'in_cart'];

    public const SOURCES = ['plan', 'manual', 'alexa', 'claude', 'siri'];

    protected $fillable = [
        'household_id', 'list_id', 'grocery_item_id', 'store_id', 'qty', 'unit', 'note',
        'status', 'source', 'added_by_membership_id', 'checked_by_membership_id', 'checked_at',
    ];

    protected function casts(): array
    {
        return [
            'qty' => 'float',
            'checked_at' => 'datetime',
        ];
    }

    public function list(): BelongsTo
    {
        return $this->belongsTo(GroceryList::class, 'list_id');
    }

    public function groceryItem(): BelongsTo
    {
        return $this->belongsTo(GroceryItem::class);
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function addedBy(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'added_by_membership_id');
    }

    public function checkedBy(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'checked_by_membership_id');
    }

    /** The planned recipes that put this item on the list, with each recipe's wording for it. */
    public function recipes(): BelongsToMany
    {
        return $this->belongsToMany(Recipe::class, 'list_item_recipes')
            ->withPivot('note')
            ->withTimestamps()
            ->orderBy('recipes.name');
    }
}
