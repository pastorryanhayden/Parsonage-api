<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class RecipeResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'kind' => $this->kind,
            'servings' => $this->servings,
            'source_url' => $this->source_url,
            'notes' => $this->notes,
            'tags' => $this->tags ?? [],
            'ingredients' => $this->whenLoaded('ingredients', fn () => $this->ingredients->map(fn ($i) => [
                'id' => $i->id,
                'grocery_item' => new GroceryItemResource($i->groceryItem),
                'qty' => $i->qty,
                'unit' => $i->unit,
                'note' => $i->note,
            ])),
        ];
    }
}
