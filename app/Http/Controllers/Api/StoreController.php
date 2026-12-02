<?php

namespace App\Http\Controllers\Api;

use App\Http\Resources\StoreResource;
use App\Models\Store;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

class StoreController extends ApiController
{
    public function index(): AnonymousResourceCollection
    {
        return StoreResource::collection(Store::query()->orderBy('sort')->orderBy('id')->get());
    }

    public function store(Request $request): JsonResponse
    {
        $this->requireManager();

        $data = $request->validate([
            'name' => ['required', 'string', 'max:60'],
            'walk_from' => ['nullable', Rule::in(['front', 'back'])],
        ]);

        $store = Store::create([
            'name' => $data['name'],
            'walk_from' => $data['walk_from'] ?? 'front',
            'sort' => (Store::query()->max('sort') ?? 0) + 1,
        ]);

        return (new StoreResource($store))->response()->setStatusCode(201);
    }

    public function update(Request $request, Store $store): StoreResource
    {
        $this->requireManager();

        $store->update($request->validate([
            'name' => ['sometimes', 'string', 'max:60'],
            'walk_from' => ['sometimes', Rule::in(['front', 'back'])],
            'sort' => ['sometimes', 'integer', 'min:0'],
        ]));

        return new StoreResource($store);
    }

    /** Items that lived at this store go back to "Either". */
    public function destroy(Store $store): JsonResponse
    {
        $this->requireManager();

        $store->delete();

        return response()->json(null, 204);
    }
}
