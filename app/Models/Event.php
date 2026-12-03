<?php

namespace App\Models;

use App\Models\Concerns\BelongsToHousehold;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Event extends Model
{
    use BelongsToHousehold;

    public const KINDS = ['event', 'birthday', 'anniversary'];

    protected $fillable = [
        'household_id', 'title', 'starts_at', 'ends_at', 'all_day', 'rrule', 'exdates', 'location', 'notes',
        'kind', 'source', 'calendar_subscription_id', 'named_calendar_id', 'external_uid',
    ];

    protected function casts(): array
    {
        return [
            'starts_at' => 'immutable_datetime',
            'ends_at' => 'immutable_datetime',
            'all_day' => 'boolean',
            'exdates' => 'array',
        ];
    }

    public function members(): BelongsToMany
    {
        return $this->belongsToMany(Membership::class, 'event_members');
    }

    public function namedCalendar(): BelongsTo
    {
        return $this->belongsTo(NamedCalendar::class);
    }

    public function subscription(): BelongsTo
    {
        return $this->belongsTo(CalendarSubscription::class, 'calendar_subscription_id');
    }

    public function isReadOnly(): bool
    {
        return $this->calendar_subscription_id !== null;
    }

    /** Events that are for this person, directly or through their subscribed calendar. */
    public function scopeForMember(Builder $query, int $membershipId): Builder
    {
        return $query->where(fn (Builder $q) => $q
            ->whereHas('members', fn ($m) => $m->whereKey($membershipId))
            ->orWhereHas('subscription', fn ($s) => $s->where('membership_id', $membershipId)));
    }

    /** What one person's calendar shows: their own events plus whole-family ones. */
    public function scopeVisibleTo(Builder $query, int $membershipId): Builder
    {
        return $query->where(fn (Builder $q) => $q
            ->forMember($membershipId)
            ->orWhere(fn (Builder $family) => $family
                ->doesntHave('members')
                ->where(fn (Builder $s) => $s
                    ->whereNull('calendar_subscription_id')
                    ->orWhereHas('subscription', fn ($sub) => $sub->whereNull('membership_id')))));
    }
}
