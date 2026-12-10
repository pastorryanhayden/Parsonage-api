<?php

namespace App\Http\Controllers\Api;

use App\Http\Resources\ListItemResource;
use App\Models\GroceryItem;
use App\Models\GroceryList;
use App\Models\ListItem;
use App\Services\QuickAdd;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ListItemController extends ApiController
{
    /**
     * Quick add: "paper towels" by name (or a grocery_item_id). It shows at
     * every store; store_id is still accepted from older app builds and ignored.
     */
    public function store(Request $request, GroceryList $list, QuickAdd $quickAdd): JsonResponse
    {
        $householdId = $this->household()->id;

        $data = $request->validate([
            'name' => ['required_without:grocery_item_id', 'string', 'max:100'],
            'grocery_item_id' => ['nullable', 'integer', Rule::exists('grocery_items', 'id')->where('household_id', $householdId)],
            'store_id' => ['nullable', 'integer', Rule::exists('stores', 'id')->where('household_id', $householdId)],
            'qty' => ['nullable', 'numeric', 'min:0'],
            'unit' => ['nullable', 'string', 'max:30'],
            'note' => ['nullable', 'string', 'max:150'],
            'source' => ['nullable', Rule::in(['manual', 'alexa', 'claude', 'siri'])],
        ]);

        $item = isset($data['grocery_item_id'])
            ? GroceryItem::query()->findOrFail($data['grocery_item_id'])
            : $data['name'];

        [$listItem, $already] = $quickAdd->add($list, $item, $this->member(), $data['source'] ?? 'manual', $data);

        $resource = new ListItemResource($listItem->load(['groceryItem', 'list', 'addedBy', 'recipes']));

        return $already
            ? $resource->additional(['already_on_list' => true])->response()
            : $resource->response()->setStatusCode(201);
    }

    /**
     * Check off (status in_cart), uncheck (needed), "we're out" from the
     * pantry check (needed), or change store, qty and note.
     */
    public function update(Request $request, ListItem $listItem): ListItemResource
    {
        $householdId = $this->household()->id;

        $data = $request->validate([
            'status' => ['sometimes', Rule::in(ListItem::STATUSES)],
            'store_id' => ['sometimes', 'nullable', 'integer', Rule::exists('stores', 'id')->where('household_id', $householdId)],
            'qty' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'unit' => ['sometimes', 'nullable', 'string', 'max:30'],
            'note' => ['sometimes', 'nullable', 'string', 'max:150'],
            'remember_store' => ['sometimes', 'boolean'],
        ]);

        if (isset($data['status']) && $data['status'] !== $listItem->status) {
            $checked = $data['status'] === 'in_cart';
            $listItem->checked_at = $checked ? now() : null;
            $listItem->checked_by_membership_id = $checked ? $this->member()->id : null;

            // store_id records where it was checked off. Every needed item
            // shows at every store, so a returned item forgets it.
            if (! $checked) {
                $data['store_id'] = null;
            }
        }

        // remember_store is still accepted from older app builds, but items
        // no longer belong to a store.
        $listItem->fill(collect($data)->except('remember_store')->all())->save();

        return new ListItemResource($listItem->load(['groceryItem', 'list', 'addedBy', 'checkedBy', 'recipes']));
    }

    public function destroy(ListItem $listItem): JsonResponse
    {
        $listItem->delete();

        return response()->json(null, 204);
    }
}
