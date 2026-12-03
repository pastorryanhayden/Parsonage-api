<?php

namespace App\Models;

use App\Models\Concerns\BelongsToHousehold;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class IcalFeed extends Model
{
    use BelongsToHousehold;

    protected $fillable = ['household_id', 'membership_id', 'named_calendar_id', 'token', 'include_meals', 'revoked_at'];

    protected $hidden = ['token'];

    protected function casts(): array
    {
        return ['revoked_at' => 'datetime', 'include_meals' => 'boolean'];
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'membership_id');
    }

    public function namedCalendar(): BelongsTo
    {
        return $this->belongsTo(NamedCalendar::class);
    }

    public function url(): string
    {
        return url("/api/ical/{$this->token}.ics");
    }
}
