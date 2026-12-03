<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class IcalFeedResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'member_id' => $this->membership_id,
            'named_calendar_id' => $this->named_calendar_id,
            'name' => $this->namedCalendar?->name ?? $this->member?->name ?? 'Whole family',
            'include_meals' => $this->include_meals,
            'url' => $this->url(),
            'webcal_url' => preg_replace('#^https?://#', 'webcal://', $this->url()),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
