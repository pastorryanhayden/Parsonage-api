<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class GroceryItemResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'default_store_id' => $this->default_store_id,
            'section_id' => $this->section_id,
            'is_staple' => $this->is_staple,
            'aliases' => $this->aliases ?? [],
        ];
    }
}
