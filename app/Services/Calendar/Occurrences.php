<?php

namespace App\Services\Calendar;

use App\Models\Event;
use App\Models\Membership;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Sabre\VObject\Recur\RRuleIterator;

/**
 * Turns stored events into the dated occurrences a calendar shows.
 *
 * Timed events are stored in UTC and repeat in the family's time zone, so
 * "Sundays at 10:30" stays 10:30 across daylight saving. All-day events keep
 * their calendar dates.
 */
class Occurrences
{
    /** Stop expanding a single repeating event after this many steps. */
    public const MAX_STEPS = 5000;

    /**
     * Occurrences between two local dates (inclusive), sorted by start.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function between(CarbonImmutable $firstDay, CarbonImmutable $lastDay, string $tz, ?int $memberId = null, ?int $calendarId = null, ?int $householdId = null): Collection
    {
        $from = CarbonImmutable::parse($firstDay->toDateString(), $tz);
        $to = CarbonImmutable::parse($lastDay->toDateString(), $tz)->addDay();

        $query = Event::query()
            ->when($householdId, fn ($q) => $q->where('household_id', $householdId))
            ->with(['members', 'subscription.member', 'namedCalendar'])
            ->when($calendarId, fn ($q) => $q->where('named_calendar_id', $calendarId))
            ->where(fn (Builder $q) => $q
                ->whereNotNull('rrule')->where('starts_at', '<', $to->utc()->addDay())
                ->orWhere(fn (Builder $one) => $one
                    ->whereNull('rrule')
                    ->where('starts_at', '<', $to->utc()->addDay())
                    ->whereRaw('coalesce(ends_at, starts_at) >= ?', [$from->utc()->subDays(2)->format('Y-m-d H:i:s')])));

        if ($memberId !== null) {
            $query->visibleTo($memberId);
        }

        $events = $query->get();
        $people = $this->people($events->pluck('household_id')->unique()->all());

        return $events
            ->flatMap(fn (Event $event) => collect($this->expand($event, $from, $to, $tz))
                ->map(fn (array $span) => $this->present($event, $span[0], $span[1], $tz, $people[$event->household_id] ?? collect())))
            ->sortBy([['all_day', 'desc'], ['sort_key', 'asc'], ['title', 'asc']])
            ->values()
            ->map(fn (array $o) => collect($o)->except('sort_key')->all());
    }

    /**
     * Every [start, end) of the event that overlaps [from, to), in the given zone.
     *
     * @return list<array{0: CarbonImmutable, 1: CarbonImmutable}>
     */
    public function expand(Event $event, CarbonImmutable $from, CarbonImmutable $to, string $tz): array
    {
        [$start, $end] = $this->firstSpan($event, $tz);

        if (! $event->rrule) {
            return $this->overlaps($start, $end, $from, $to) ? [[$start, $end]] : [];
        }

        $days = $event->all_day ? (int) $start->diffInDays($end) : 0;
        $seconds = $event->all_day ? 0 : $end->getTimestamp() - $start->getTimestamp();
        $skipped = array_flip($event->exdates ?? []);

        $spans = [];
        $iterator = new RRuleIterator($event->rrule, $start);

        for ($step = 0; $step < self::MAX_STEPS && $iterator->valid(); $step++, $iterator->next()) {
            $current = $iterator->current();
            if ($current === null) {
                break;
            }

            $occurrence = CarbonImmutable::instance($current)->setTimezone($tz);
            if ($occurrence->gte($to)) {
                break;
            }

            $occurrenceEnd = $event->all_day ? $occurrence->addDays($days) : $occurrence->addSeconds($seconds);

            if (! isset($skipped[$occurrence->toDateString()]) && $this->overlaps($occurrence, $occurrenceEnd, $from, $to)) {
                $spans[] = [$occurrence, $occurrenceEnd];
            }
        }

        return $spans;
    }

    /**
     * The event's own first [start, end) in local time. All-day ends are exclusive here.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public function firstSpan(Event $event, string $tz): array
    {
        if ($event->all_day) {
            $start = CarbonImmutable::parse($event->starts_at->toDateString(), $tz);
            $last = $event->ends_at ? CarbonImmutable::parse($event->ends_at->toDateString(), $tz) : $start;

            return [$start, $last->max($start)->addDay()];
        }

        $start = $event->starts_at->setTimezone($tz);
        $end = $event->ends_at?->setTimezone($tz);

        return [$start, $end && $end->gt($start) ? $end : $start];
    }

    private function overlaps(CarbonImmutable $start, CarbonImmutable $end, CarbonImmutable $from, CarbonImmutable $to): bool
    {
        if ($end->equalTo($start)) {
            return $start->gte($from) && $start->lt($to);
        }

        return $start->lt($to) && $end->gt($from);
    }

    /**
     * Each family's members, keyed by household and then membership id.
     *
     * @param  list<int>  $householdIds
     * @return array<int, Collection<int, Membership>>
     */
    private function people(array $householdIds): array
    {
        if ($householdIds === []) {
            return [];
        }

        return Membership::query()->whereIn('household_id', $householdIds)->get()
            ->groupBy('household_id')
            ->map(fn (Collection $members) => $members->keyBy('id'))
            ->all();
    }

    /**
     * @param  Collection<int, Membership>  $people
     * @return array<string, mixed>
     */
    private function present(Event $event, CarbonImmutable $start, CarbonImmutable $end, string $tz, Collection $people): array
    {
        $members = $event->members;
        $subscription = $event->subscription;

        // "Noah: Renflexus" shows as "Renflexus" in Noah's color; the name moves to `who`.
        $label = EventLabel::split($event->title, $people->pluck('name', 'id')->all());
        $named = $people->only($label['member_ids'])->values();

        $colors = $members->pluck('color')->filter()->values()->all();
        if ($colors === []) {
            $colors = $named->pluck('color')->filter()->values()->all();
        }
        if ($colors === [] && $subscription) {
            $colors = array_values(array_filter([$subscription->color ?? $subscription->member?->color]));
        }

        $who = $members->isNotEmpty() ? $members : $named;
        if ($who->isEmpty() && $subscription?->member) {
            $who = collect([$subscription->member]);
        }

        return [
            'id' => $event->id.':'.$start->toDateString(),
            'event_id' => $event->id,
            'title' => $event->title,
            'display_title' => $label['title'],
            'who' => $who->isEmpty() ? null : $who->pluck('name')->join(', ', ' and '),
            'all_day' => $event->all_day,
            'date' => $start->toDateString(),
            'starts_at' => $event->all_day ? null : $start->toIso8601String(),
            'ends_at' => $event->all_day || $end->equalTo($start) ? null : $end->toIso8601String(),
            'end_date' => $event->all_day || $end->gt($start) ? $end->subSecond()->toDateString() : $start->toDateString(),
            'location' => $event->location,
            'notes' => $event->notes,
            'kind' => $event->kind,
            'repeats' => $event->rrule !== null,
            'member_ids' => $members->pluck('id')->all() ?: array_values(array_filter([$subscription?->membership_id])),
            'colors' => $colors,
            'calendar' => $subscription?->name ?? $event->namedCalendar?->name,
            'read_only' => $event->isReadOnly(),
            'sort_key' => $start->getTimestamp(),
        ];
    }
}
