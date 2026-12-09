<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ListItemResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'list_id' => $this->list_id,
            'list_name' => $this->whenLoaded('list', fn () => $this->list->name),
            'grocery_item' => new GroceryItemResource($this->groceryItem),
            'store_id' => $this->store_id,
            'qty' => $this->qty,
            'unit' => $this->unit,
            'note' => $this->note,
            // Which recipes this is for, so "cheese" reads "for Tacos: shredded cheddar".
            'recipes' => $this->whenLoaded('recipes', fn () => $this->recipes->map(fn ($recipe) => [
                'id' => $recipe->id,
                'name' => $recipe->name,
                'note' => $recipe->pivot->note,
            ])->values()),
            'status' => $this->status,
            'source' => $this->source,
            'added_by' => $this->addedBy?->name,
            'checked_by' => $this->checkedBy?->name,
            'checked_at' => $this->checked_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
