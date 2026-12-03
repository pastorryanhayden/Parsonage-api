<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'email_verified' => $this->email_verified_at !== null,
            'has_password' => $this->hasPassword(),
            'has_apple' => $this->apple_sub !== null,
            'two_factor_enabled' => $this->hasTwoFactor(),
            'memberships' => $this->whenLoaded('memberships', fn () => $this->memberships->map(fn ($m) => [
                'id' => $m->id,
                'role' => $m->role,
                'color' => $m->color,
                'household' => ['id' => $m->household->id, 'name' => $m->household->name],
            ])),
        ];
    }
}
