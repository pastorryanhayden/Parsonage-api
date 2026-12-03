<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class HouseholdResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'timezone' => $this->timezone,
            'members' => MembershipResource::collection($this->whenLoaded('memberships')),
            'stores' => StoreResource::collection($this->whenLoaded('stores')),
            'sections' => SectionResource::collection($this->whenLoaded('sections')),
        ];
    }
}
