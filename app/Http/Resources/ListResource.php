<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ListResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'kind' => $this->kind,
            'owner_membership_id' => $this->owner_membership_id,
            'archived_at' => $this->archived_at?->toIso8601String(),
            'items' => ListItemResource::collection($this->whenLoaded('items')),
        ];
    }
}
