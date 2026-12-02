<?php

namespace App\Http\Controllers\Api;

use App\Http\Resources\ListItemResource;
use App\Models\GroceryItem;
use App\Models\GroceryList;
use App\Models\ListItem;
use App\Services\GroceryItemMatcher;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ListItemController extends ApiController
{
    /**
     * Quick add: "paper towels" by name (or a grocery_item_id). A known item
     * lands on its store; a new one goes to "Either" unless a store is given,
     * and then it remembers that store next time.
     */
    public function store(Request $request, GroceryList $list, GroceryItemMatcher $matcher): JsonResponse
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
            : $matcher->findOrCreate($data['name']);

        if (! empty($data['store_id']) && ! $item->default_store_id) {
            $item->update(['default_store_id' => $data['store_id']]);
        }

        // Already on this list and not bought yet: don't add a second row.
        $existing = $list->items()
            ->where('grocery_item_id', $item->id)
            ->where('status', 'needed')
            ->first();

        if ($existing) {
            return (new ListItemResource($existing->load(['groceryItem', 'list', 'addedBy'])))
                ->additional(['already_on_list' => true])
                ->response();
        }

        $listItem = $list->items()->create([
            'grocery_item_id' => $item->id,
            'store_id' => $data['store_id'] ?? $item->default_store_id,
            'qty' => $data['qty'] ?? null,
            'unit' => $data['unit'] ?? null,
            'note' => $data['note'] ?? null,
            'status' => 'needed',
            'source' => $data['source'] ?? 'manual',
            'added_by_membership_id' => $this->member()->id,
        ]);

        return (new ListItemResource($listItem->load(['groceryItem', 'list', 'addedBy'])))
            ->response()
            ->setStatusCode(201);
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
        }

        $listItem->fill(collect($data)->except('remember_store')->all())->save();

        if (($data['remember_store'] ?? false) && ! empty($data['store_id'])) {
            $listItem->groceryItem->update(['default_store_id' => $data['store_id']]);
        }

        return new ListItemResource($listItem->load(['groceryItem', 'list', 'addedBy', 'checkedBy']));
    }

    public function destroy(ListItem $listItem): JsonResponse
    {
        $listItem->delete();

        return response()->json(null, 204);
    }
}
