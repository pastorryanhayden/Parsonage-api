<?php

namespace App\Http\Controllers\Api;

use App\Http\Resources\GroceryItemResource;
use App\Models\GroceryItem;
use App\Models\ListItem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

class GroceryItemController extends ApiController
{
    /** ?search=chee for smart add; ?staples=1 for the staples list. */
    public function index(Request $request): AnonymousResourceCollection
    {
        $query = GroceryItem::query()->orderBy('name');

        if ($request->filled('search')) {
            $query->matching($request->string('search'))->limit(20);
        }

        if ($request->boolean('staples')) {
            $query->where('is_staple', true);
        }

        return GroceryItemResource::collection($query->get());
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request, creating: true);

        $item = GroceryItem::create($data);

        return (new GroceryItemResource($item))->response()->setStatusCode(201);
    }

    /**
     * Teach the app where something is bought. Setting a store also moves
     * any open list rows for this item out of "Either".
     */
    public function update(Request $request, GroceryItem $groceryItem): GroceryItemResource
    {
        $data = $this->validated($request, creating: false, item: $groceryItem);

        $groceryItem->update($data);

        if (array_key_exists('default_store_id', $data) && $data['default_store_id']) {
            ListItem::query()
                ->where('grocery_item_id', $groceryItem->id)
                ->whereNull('store_id')
                ->whereIn('status', ['needed', 'pantry_check'])
                ->update(['store_id' => $data['default_store_id']]);
        }

        return new GroceryItemResource($groceryItem);
    }

    public function destroy(GroceryItem $groceryItem): JsonResponse
    {
        $groceryItem->delete();

        return response()->json(null, 204);
    }

    private function validated(Request $request, bool $creating, ?GroceryItem $item = null): array
    {
        $householdId = $this->household()->id;

        return $request->validate([
            'name' => [$creating ? 'required' : 'sometimes', 'string', 'max:100',
                Rule::unique('grocery_items', 'name')->where('household_id', $householdId)->ignore($item?->id)],
            'default_store_id' => ['sometimes', 'nullable', 'integer', Rule::exists('stores', 'id')->where('household_id', $householdId)],
            'section_id' => ['sometimes', 'nullable', 'integer', Rule::exists('sections', 'id')->where('household_id', $householdId)],
            'is_staple' => ['sometimes', 'boolean'],
            'aliases' => ['sometimes', 'nullable', 'array'],
            'aliases.*' => ['string', 'max:100'],
        ]);
    }
}
