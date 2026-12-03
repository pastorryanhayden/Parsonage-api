<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class MealPlanEntryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'date' => $this->date->toDateString(),
            'meal' => $this->meal,
            'kind' => $this->kind,
            'recipe' => $this->recipe ? ['id' => $this->recipe->id, 'name' => $this->recipe->name, 'kind' => $this->recipe->kind] : null,
            'text' => $this->text,
            'servings' => $this->servings,
        ];
    }
}
