<?php

namespace App\Http\Resources;

use App\Support\CurrentHousehold;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class EventResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $tz = app(CurrentHousehold::class)->household()->timezone ?: 'America/Chicago';

        return [
            'id' => $this->id,
            'title' => $this->title,
            'named_calendar_id' => $this->named_calendar_id,
            'all_day' => $this->all_day,
            'start_date' => $this->all_day ? $this->starts_at->toDateString() : null,
            'end_date' => $this->all_day ? ($this->ends_at ?? $this->starts_at)->toDateString() : null,
            'starts_at' => $this->all_day ? null : $this->starts_at->setTimezone($tz)->toIso8601String(),
            'ends_at' => $this->all_day || ! $this->ends_at ? null : $this->ends_at->setTimezone($tz)->toIso8601String(),
            'rrule' => $this->rrule,
            'skipped_dates' => $this->exdates ?? [],
            'location' => $this->location,
            'notes' => $this->notes,
            'kind' => $this->kind,
            'source' => $this->source,
            'member_ids' => $this->whenLoaded('members', fn () => $this->members->pluck('id')),
            'calendar' => $this->whenLoaded('subscription', fn () => $this->subscription?->name),
            'read_only' => $this->isReadOnly(),
        ];
    }
}
