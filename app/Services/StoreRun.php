<?php

namespace App\Services;

use App\Models\ListItem;
use App\Models\Section;
use App\Models\Store;
use Illuminate\Support\Collection;

/**
 * One store's shopping run across every open list. Every item still needed
 * shows at every store: you pick the store you're standing in, and the list
 * comes back in the order you walk that store's sections. Then what's
 * already been checked off at this store.
 *
 * A list item's store_id is where it was checked off, not where it has to
 * be bought. "either" is always empty; it stays in the response so older
 * app builds that still read it keep working.
 */
class StoreRun
{
    /** @return array{either: Collection, sections: Collection, in_cart: Collection} */
    public function for(Store $store): array
    {
        $items = ListItem::query()
            ->whereIn('status', ['needed', 'in_cart'])
            ->whereHas('list', fn ($q) => $q->whereNull('archived_at'))
            ->with(['groceryItem.section', 'list', 'addedBy', 'checkedBy', 'recipes'])
            ->get();

        $needed = $items->where('status', 'needed');

        // Checked off here, or checked off somewhere that didn't say which store.
        $inCart = $items->where('status', 'in_cart')
            ->filter(fn (ListItem $i) => $i->store_id === null || $i->store_id == $store->id)
            ->sortByDesc('checked_at')
            ->values();

        $sections = Section::query()->orderBy('sort')->orderBy('id')->get();
        if ($store->walk_from === 'back') {
            $sections = $sections->reverse();
        }

        $byName = fn (Collection $group) => $group->sortBy(fn ($i) => mb_strtolower($i->groceryItem->name))->values();

        $grouped = $sections
            ->map(fn (Section $section) => [
                'section' => $section,
                'items' => $byName($needed->filter(fn ($i) => $i->groceryItem->section_id == $section->id)),
            ])
            ->filter(fn ($group) => $group['items']->isNotEmpty())
            ->values();

        $unsectioned = $byName($needed->filter(fn ($i) => $i->groceryItem->section_id === null));

        if ($unsectioned->isNotEmpty()) {
            $grouped->push(['section' => null, 'items' => $unsectioned]);
        }

        return ['either' => collect(), 'sections' => $grouped, 'in_cart' => $inCart];
    }
}
