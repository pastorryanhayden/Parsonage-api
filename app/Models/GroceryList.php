<?php

namespace App\Models;

use App\Models\Concerns\BelongsToHousehold;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A shopping list. Named GroceryList because "List" is reserved in PHP. */
class GroceryList extends Model
{
    use BelongsToHousehold;

    public const KINDS = ['groceries', 'person', 'event', 'other'];

    protected $table = 'lists';

    protected $fillable = ['household_id', 'name', 'kind', 'owner_membership_id', 'archived_at'];

    protected function casts(): array
    {
        return ['archived_at' => 'datetime'];
    }

    public function items(): HasMany
    {
        return $this->hasMany(ListItem::class, 'list_id');
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'owner_membership_id');
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereNull('archived_at');
    }
}
