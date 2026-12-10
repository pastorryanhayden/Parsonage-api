<?php

namespace App\Services;

use App\Models\ListItem;
use App\Models\Section;
use App\Models\Store;
use Illuminate\Support\Collection;

/**
 * One store's shopping run across every open list: items with no store
 * yet ("Either") on top, then sections in the order you walk that store,
 * then what's already in the cart.
 */
class StoreRun
{
    /** @return array{either: Collection, sections: Collection, in_cart: Collection} */
    public function for(Store $store): array
    {
        $items = ListItem::query()
            ->whereIn('status', ['needed', 'in_cart'])
            ->where(fn ($q) => $q->where('store_id', $store->id)->orWhereNull('store_id'))
            ->whereHas('list', fn ($q) => $q->whereNull('archived_at'))
            ->with(['groceryItem.section', 'list', 'addedBy', 'checkedBy', 'recipes'])
            ->get();

        $needed = $items->where('status', 'needed');
        $inCart = $items->where('status', 'in_cart')
            ->where('store_id', $store->id)
            ->sortByDesc('checked_at')
            ->values();

        $either = $needed->whereNull('store_id')->sortBy(fn ($i) => mb_strtolower($i->groceryItem->name))->values();

        $sections = Section::query()->orderBy('sort')->orderBy('id')->get();
        if ($store->walk_from === 'back') {
            $sections = $sections->reverse();
        }

        $forStore = $needed->where('store_id', $store->id);

        $grouped = $sections
            ->map(fn (Section $section) => [
                'section' => $section,
                'items' => $forStore
                    ->filter(fn ($i) => $i->groceryItem->section_id == $section->id)
                    ->sortBy(fn ($i) => mb_strtolower($i->groceryItem->name))
                    ->values(),
            ])
            ->filter(fn ($group) => $group['items']->isNotEmpty())
            ->values();

        $unsectioned = $forStore->filter(fn ($i) => $i->groceryItem->section_id === null)
            ->sortBy(fn ($i) => mb_strtolower($i->groceryItem->name))
            ->values();

        if ($unsectioned->isNotEmpty()) {
            $grouped->push(['section' => null, 'items' => $unsectioned]);
        }

        return ['either' => $either, 'sections' => $grouped, 'in_cart' => $inCart];
    }
}
