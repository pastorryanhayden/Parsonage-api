<?php

namespace App\Services;

use App\Models\GroceryList;
use App\Models\ListItem;
use App\Models\MealPlanEntry;
use App\Models\Membership;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * "Build my list": for each planned recipe, scale its ingredients to the
 * planned servings, merge by grocery item and unit, send staples to the
 * pantry check, and add the rest with each item's default store.
 *
 * Each item remembers which recipes it's for, so "cheese" can read
 * "for Tacos: shredded cheddar" in the store.
 *
 * Re-running replaces the earlier plan items that haven't gone in the cart,
 * so swapping a night and rebuilding fixes the list. Nights marked out
 * (a party, eating out) are skipped.
 */
class ListBuilder
{
    /**
     * @return array{meals: int, nights_out: int, added: int, merged: int, pantry_check: int, skipped: int, replaced: int, summary: string}
     */
    public function build(GroceryList $list, CarbonInterface $from, CarbonInterface $to, ?Membership $by = null): array
    {
        $range = [$from->toDateString(), $to->toDateString()];

        $entries = MealPlanEntry::query()
            ->whereBetween('date', $range)
            ->where('kind', '!=', MealPlanEntry::KIND_OUT)
            ->whereNotNull('recipe_id')
            ->with('recipe.ingredients.groceryItem')
            ->get();

        $nightsOut = MealPlanEntry::query()
            ->whereBetween('date', $range)
            ->where('kind', MealPlanEntry::KIND_OUT)
            ->count();

        $lines = [];
        $merged = 0;

        foreach ($entries as $entry) {
            $recipe = $entry->recipe;
            if (! $recipe) {
                continue;
            }

            $factor = ($entry->servings && $recipe->servings) ? $entry->servings / $recipe->servings : 1;

            foreach ($recipe->ingredients as $ingredient) {
                $unit = $ingredient->unit ? mb_strtolower(trim($ingredient->unit)) : null;
                $key = $ingredient->grocery_item_id.'|'.$unit;
                $qty = $ingredient->qty !== null ? round($ingredient->qty * $factor, 3) : null;

                if (isset($lines[$key])) {
                    $merged++;
                    $lines[$key]['qty'] = $this->sum($lines[$key]['qty'], $qty);
                    $lines[$key]['recipes'][$recipe->id] ??= $ingredient->note;

                    continue;
                }

                $lines[$key] = [
                    'item' => $ingredient->groceryItem,
                    'unit' => $unit,
                    'qty' => $qty,
                    'recipes' => [$recipe->id => $ingredient->note],
                ];
            }
        }

        return DB::transaction(function () use ($list, $lines, $merged, $entries, $nightsOut, $by) {
            $replaced = $list->items()
                ->where('source', 'plan')
                ->whereIn('status', ['needed', 'pantry_check'])
                ->delete();

            // Hand-added items and anything already in the cart count as covered.
            $alreadyListed = $list->items()
                ->where(fn ($q) => $q
                    ->where(fn ($q) => $q->where('source', '!=', 'plan')->where('status', 'needed'))
                    ->orWhere('status', 'in_cart'))
                ->get()
                ->keyBy('grocery_item_id');

            $added = $pantry = $skipped = 0;

            foreach ($lines as $line) {
                $item = $line['item'];

                if ($alreadyListed->has($item->id)) {
                    // Still say which recipes it's for, even when it was added by hand.
                    $alreadyListed[$item->id]->recipes()->syncWithoutDetaching($this->pivot($line['recipes']));
                    $skipped++;

                    continue;
                }

                $listItem = ListItem::create([
                    'list_id' => $list->id,
                    'grocery_item_id' => $item->id,
                    'store_id' => $item->default_store_id,
                    'qty' => $line['qty'],
                    'unit' => $line['unit'],
                    'status' => $item->is_staple ? 'pantry_check' : 'needed',
                    'source' => 'plan',
                    'added_by_membership_id' => $by?->id,
                ]);

                $listItem->recipes()->attach($this->pivot($line['recipes']));

                $item->is_staple ? $pantry++ : $added++;
            }

            return [
                'meals' => $entries->count(),
                'nights_out' => $nightsOut,
                'added' => $added,
                'merged' => $merged,
                'pantry_check' => $pantry,
                'skipped' => $skipped,
                'replaced' => $replaced,
                'summary' => $this->summary($added, $merged, $pantry, $skipped, $nightsOut),
            ];
        });
    }

    /** @param  array<int, ?string>  $recipes  recipe id => that recipe's note on the ingredient */
    private function pivot(array $recipes): array
    {
        return collect($recipes)->map(fn ($note) => ['note' => $note])->all();
    }

    private function sum(?float $a, ?float $b): ?float
    {
        return ($a === null && $b === null) ? null : round(($a ?? 0) + ($b ?? 0), 3);
    }

    private function summary(int $added, int $merged, int $pantry, int $skipped, int $nightsOut = 0): string
    {
        $parts = ["{$added} ".($added === 1 ? 'item' : 'items').' added'];

        if ($merged) {
            $parts[] = "{$merged} merged";
        }
        if ($pantry) {
            $parts[] = "{$pantry} to check in the pantry";
        }
        if ($skipped) {
            $parts[] = "{$skipped} already on the list";
        }

        $summary = ucfirst(implode(', ', $parts)).'.';

        if ($nightsOut) {
            $summary .= " Skipped {$nightsOut} ".($nightsOut === 1 ? 'night' : 'nights').' out.';
        }

        return $summary;
    }
}
