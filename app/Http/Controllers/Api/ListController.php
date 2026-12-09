<?php

namespace App\Http\Controllers\Api;

use App\Http\Resources\ListResource;
use App\Models\GroceryList;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

class ListController extends ApiController
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $query = GroceryList::query()->orderBy('id');

        if (! $request->boolean('archived')) {
            $query->open();
        }

        return ListResource::collection($query->get());
    }

    public function show(GroceryList $list): ListResource
    {
        return new ListResource($list->load(['items' => fn ($q) => $q->orderBy('status')->orderBy('id'), 'items.groceryItem', 'items.addedBy', 'items.checkedBy', 'items.recipes']));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'kind' => ['nullable', Rule::in(GroceryList::KINDS)],
            'owner_membership_id' => ['nullable', 'integer', Rule::exists('memberships', 'id')->where('household_id', $this->household()->id)],
        ]);

        $list = GroceryList::create([
            'name' => $data['name'],
            'kind' => $data['kind'] ?? 'other',
            'owner_membership_id' => $data['owner_membership_id'] ?? null,
        ]);

        return (new ListResource($list))->response()->setStatusCode(201);
    }

    public function update(Request $request, GroceryList $list): ListResource
    {
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:100'],
            'archived' => ['sometimes', 'boolean'],
        ]);

        if (array_key_exists('archived', $data)) {
            $list->archived_at = $data['archived'] ? now() : null;
        }

        $list->fill(collect($data)->only('name')->all())->save();

        return new ListResource($list);
    }

    public function destroy(GroceryList $list): JsonResponse
    {
        $list->delete();

        return response()->json(null, 204);
    }
}
