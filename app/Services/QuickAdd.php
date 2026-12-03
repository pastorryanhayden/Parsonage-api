<?php

namespace App\Services;

use App\Models\GroceryItem;
use App\Models\GroceryList;
use App\Models\ListItem;
use App\Models\Membership;

/**
 * Puts an item on a list by name, the same way whether it came from the app,
 * Claude or Alexa. A known item lands on its store; a new one waits in
 * "Either" unless a store is given, and then remembers that store.
 */
class QuickAdd
{
    public function __construct(private GroceryItemMatcher $matcher) {}

    /**
     * @param  array{store_id?: ?int, qty?: ?float, unit?: ?string, note?: ?string}  $details
     * @return array{0: ListItem, 1: bool} the row, and whether it was already on the list
     */
    public function add(GroceryList $list, GroceryItem|string $item, ?Membership $by, string $source = 'manual', array $details = []): array
    {
        $item = $item instanceof GroceryItem ? $item : $this->matcher->findOrCreate($item);

        if (! empty($details['store_id']) && ! $item->default_store_id) {
            $item->update(['default_store_id' => $details['store_id']]);
        }

        // Already on this list and not bought yet: don't add a second row.
        $existing = $list->items()
            ->where('grocery_item_id', $item->id)
            ->where('status', 'needed')
            ->first();

        if ($existing) {
            return [$existing, true];
        }

        $row = $list->items()->create([
            'grocery_item_id' => $item->id,
            'store_id' => $details['store_id'] ?? $item->default_store_id,
            'qty' => $details['qty'] ?? null,
            'unit' => $details['unit'] ?? null,
            'note' => $details['note'] ?? null,
            'status' => 'needed',
            'source' => $source,
            'added_by_membership_id' => $by?->id,
        ]);

        return [$row, false];
    }

    /**
     * "milk, eggs and bread" as three names. A name with "and" in it that the
     * family already has ("mac and cheese") stays whole.
     *
     * @return list<string>
     */
    public function split(string $spoken): array
    {
        $spoken = trim(preg_replace('/\s+/', ' ', $spoken));
        if ($spoken === '') {
            return [];
        }

        if ($this->matcher->find($spoken)) {
            return [$spoken];
        }

        $names = [];
        foreach (preg_split('/\s*,\s*/', $spoken) as $chunk) {
            $chunk = preg_replace('/^(and|also)\s+/i', '', trim($chunk));
            if ($chunk === '') {
                continue;
            }

            if ($this->matcher->find($chunk)) {
                $names[] = $chunk;

                continue;
            }

            foreach (preg_split('/\s+(?:and|&)\s+/i', $chunk) as $part) {
                if (trim($part) !== '') {
                    $names[] = trim($part);
                }
            }
        }

        return array_values(array_unique($names));
    }

    /** The open Groceries list, made if the family has none. */
    public function groceries(): GroceryList
    {
        return GroceryList::query()->open()->where('kind', 'groceries')->orderBy('id')->first()
            ?? GroceryList::create(['name' => 'Groceries', 'kind' => 'groceries']);
    }
}
