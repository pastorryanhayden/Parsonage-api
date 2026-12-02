<?php

namespace App\Services;

use App\Models\GroceryItem;

/** Finds the household's grocery item for a typed or spoken name, or makes one. */
class GroceryItemMatcher
{
    public function find(string $name): ?GroceryItem
    {
        $needle = $this->normalize($name);

        if ($needle === '') {
            return null;
        }

        $exact = GroceryItem::query()->whereRaw('lower(name) = ?', [$needle])->first();

        if ($exact) {
            return $exact;
        }

        // Aliases are a short JSON array; check them in PHP for exact matches.
        return GroceryItem::query()
            ->whereRaw('lower(aliases) like ?', ['%'.$needle.'%'])
            ->get()
            ->first(fn (GroceryItem $item) => collect($item->aliases ?? [])
                ->contains(fn ($alias) => $this->normalize((string) $alias) === $needle));
    }

    public function findOrCreate(string $name): GroceryItem
    {
        return $this->find($name) ?? GroceryItem::create(['name' => $this->clean($name)]);
    }

    private function clean(string $name): string
    {
        return preg_replace('/\s+/', ' ', trim($name));
    }

    private function normalize(string $name): string
    {
        return mb_strtolower($this->clean($name));
    }
}
