<?php

namespace App\Http\Controllers\Api;

use App\Http\Resources\RecipeResource;
use App\Models\GroceryItem;
use App\Models\Recipe;
use App\Services\GroceryItemMatcher;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class RecipeController extends ApiController
{
    public function __construct(private GroceryItemMatcher $matcher) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $query = Recipe::query()->orderBy('name');

        if ($request->filled('search')) {
            $query->whereRaw('lower(name) like ?', ['%'.mb_strtolower($request->string('search')).'%']);
        }

        if ($request->filled('tag')) {
            $tag = mb_strtolower($request->string('tag'));
            $query->whereRaw('lower(tags) like ?', ['%"'.$tag.'"%']);
        }

        if ($request->filled('kind')) {
            $query->where('kind', $request->string('kind'));
        }

        return RecipeResource::collection($query->get());
    }

    public function show(Recipe $recipe): RecipeResource
    {
        return new RecipeResource($recipe->load('ingredients.groceryItem'));
    }

    /**
     * Ingredients come by name ("shredded cheese") or grocery_item_id; a new
     * name becomes a new grocery item, so the store is learned once.
     */
    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request, creating: true);

        $recipe = DB::transaction(function () use ($data) {
            $recipe = Recipe::create(collect($data)->except('ingredients')->all() + ['kind' => 'full']);
            $this->syncIngredients($recipe, $data['ingredients'] ?? []);

            return $recipe;
        });

        return (new RecipeResource($recipe->load('ingredients.groceryItem')))->response()->setStatusCode(201);
    }

    /** Sending ingredients replaces the whole list; leaving them out keeps it. */
    public function update(Request $request, Recipe $recipe): RecipeResource
    {
        $data = $this->validated($request, creating: false);

        DB::transaction(function () use ($recipe, $data) {
            $recipe->update(collect($data)->except('ingredients')->all());

            if (array_key_exists('ingredients', $data)) {
                $recipe->ingredients()->delete();
                $this->syncIngredients($recipe, $data['ingredients'] ?? []);
            }
        });

        return new RecipeResource($recipe->load('ingredients.groceryItem'));
    }

    public function destroy(Recipe $recipe): JsonResponse
    {
        $recipe->delete();

        return response()->json(null, 204);
    }

    private function syncIngredients(Recipe $recipe, array $ingredients): void
    {
        foreach (array_values($ingredients) as $i => $ingredient) {
            $item = isset($ingredient['grocery_item_id'])
                ? GroceryItem::query()->findOrFail($ingredient['grocery_item_id'])
                : $this->matcher->findOrCreate($ingredient['name']);

            $recipe->ingredients()->create([
                'grocery_item_id' => $item->id,
                'qty' => $ingredient['qty'] ?? null,
                'unit' => $ingredient['unit'] ?? null,
                'note' => $ingredient['note'] ?? null,
                'sort' => $i + 1,
            ]);
        }
    }

    private function validated(Request $request, bool $creating): array
    {
        return $request->validate([
            'name' => [$creating ? 'required' : 'sometimes', 'string', 'max:150'],
            'kind' => ['sometimes', Rule::in(['full', 'quick'])],
            'servings' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:100'],
            'source_url' => ['sometimes', 'nullable', 'url', 'max:2048'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:20000'],
            'tags' => ['sometimes', 'nullable', 'array'],
            'tags.*' => ['string', 'max:40'],
            'ingredients' => ['sometimes', 'nullable', 'array', 'max:100'],
            'ingredients.*.name' => ['required_without:ingredients.*.grocery_item_id', 'string', 'max:100'],
            'ingredients.*.grocery_item_id' => ['nullable', 'integer'],
            'ingredients.*.qty' => ['nullable', 'numeric', 'min:0'],
            'ingredients.*.unit' => ['nullable', 'string', 'max:30'],
            'ingredients.*.note' => ['nullable', 'string', 'max:150'],
        ]);
    }
}
