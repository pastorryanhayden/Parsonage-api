<?php

namespace App\Http\Resources;

use App\Models\JournalPhoto;
use App\Support\CurrentHousehold;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class JournalEntryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $member = app(CurrentHousehold::class)->membership();

        return [
            'id' => $this->id,
            'entry_date' => $this->entry_date->toDateString(),
            'body' => $this->body,
            'author' => [
                'membership_id' => $this->membership_id,
                'name' => $this->author?->name ?? $this->author_name,
                'color' => $this->author?->color,
            ],
            'can_edit' => $member ? $this->resource->canBeChangedBy($member) : false,
            'photos' => $this->photos->map(fn (JournalPhoto $photo) => [
                'id' => $photo->id,
                'width' => $photo->width,
                'height' => $photo->height,
                'url' => $photo->url('full'),
                'thumb_url' => $photo->url('thumb'),
            ])->values(),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
