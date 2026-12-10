<?php

namespace App\Http\Controllers\Api;

use App\Http\Resources\ListItemResource;
use App\Http\Resources\SectionResource;
use App\Http\Resources\StoreResource;
use App\Models\ListItem;
use App\Models\Store;
use App\Services\StoreRun;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ShoppingController extends ApiController
{
    /** The Walmart tab or the Aldi tab: every open list, in walking order. */
    public function run(Store $store, StoreRun $run): JsonResponse
    {
        $result = $run->for($store);

        return response()->json([
            'store' => new StoreResource($store),
            'either' => ListItemResource::collection($result['either']),
            'sections' => $result['sections']->map(fn ($group) => [
                'section' => $group['section'] ? new SectionResource($group['section']) : null,
                'items' => ListItemResource::collection($group['items']),
            ]),
            'in_cart' => ListItemResource::collection($result['in_cart']),
            'remaining' => $result['either']->count() + $result['sections']->sum(fn ($g) => $g['items']->count()),
        ]);
    }

    /** Done shopping: clear what was checked off at this store. */
    public function finish(Store $store): JsonResponse
    {
        $cleared = ListItem::query()
            ->where(fn ($q) => $q->where('store_id', $store->id)->orWhereNull('store_id'))
            ->where('status', 'in_cart')
            ->delete();

        return response()->json(['cleared' => $cleared]);
    }

    /** Staples from "Build my list": tap "we're out" to move one onto the run. */
    public function pantryCheck(): AnonymousResourceCollection
    {
        return ListItemResource::collection(
            ListItem::query()
                ->where('status', 'pantry_check')
                ->with(['groceryItem', 'list', 'recipes'])
                ->get()
                ->sortBy(fn ($i) => mb_strtolower($i->groceryItem->name))
                ->values()
        );
    }
}
