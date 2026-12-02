<?php

namespace App\Services;

use App\Models\GroceryList;
use App\Models\Household;
use App\Models\Membership;
use App\Models\Section;
use App\Models\Store;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Starts a new family: the owner, its stores, its sections and a Groceries list. */
class HouseholdSetup
{
    /** Walmart is walked back to front; Aldi front to back. */
    public const DEFAULT_STORES = [
        ['name' => 'Walmart', 'walk_from' => 'back'],
        ['name' => 'Aldi', 'walk_from' => 'front'],
    ];

    /**
     * The family's own Cozi headings, plus the fresh sections those lists
     * keep under other names, in a front-of-store-first order.
     */
    public const DEFAULT_SECTIONS = [
        'Produce', 'Bakery & Bread', 'Deli', 'Meat & Seafood', 'Dairy', 'Frozen',
        'Beverages', 'Snacks', 'Cereal', 'Baking', 'Spices', 'Dry Goods', 'Ethnic',
        'Condiments/Sauces', 'Canned Food', 'Non Food Groceries',
    ];

    /**
     * @param  list<array{name: string, walk_from?: string}>|null  $stores
     * @param  list<string>|null  $sections
     */
    public function create(User $owner, string $name, ?array $stores = null, ?array $sections = null, ?string $ownerName = null): Membership
    {
        return DB::transaction(function () use ($owner, $name, $stores, $sections, $ownerName) {
            $household = Household::create(['name' => $name]);

            $membership = Membership::create([
                'household_id' => $household->id,
                'user_id' => $owner->id,
                'name' => $ownerName ?? $owner->name,
                'role' => 'owner',
                'color' => Membership::COLORS[0],
            ]);

            foreach ($stores ?? self::DEFAULT_STORES as $i => $store) {
                Store::create([
                    'household_id' => $household->id,
                    'name' => $store['name'],
                    'walk_from' => $store['walk_from'] ?? 'front',
                    'sort' => $i + 1,
                ]);
            }

            foreach ($sections ?? self::DEFAULT_SECTIONS as $i => $section) {
                Section::create(['household_id' => $household->id, 'name' => $section, 'sort' => $i + 1]);
            }

            GroceryList::create(['household_id' => $household->id, 'name' => 'Groceries', 'kind' => 'groceries']);

            return $membership;
        });
    }

    public static function nextColor(Household $household): string
    {
        $count = Membership::withoutGlobalScopes()->where('household_id', $household->id)->count();

        return Membership::COLORS[$count % count(Membership::COLORS)];
    }
}
