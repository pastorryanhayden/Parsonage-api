<?php

namespace App\Services\Calendar;

use App\Models\Event;
use App\Models\Household;
use App\Models\MealPlanEntry;
use App\Models\Membership;
use App\Models\NamedCalendar;
use Carbon\CarbonImmutable;
use DateTimeZone;
use Sabre\VObject\Component\VCalendar;

/** Writes a family's (or one person's) calendar as an .ics feed Apple, Google and Outlook can subscribe to. */
class IcsWriter
{
    public function __construct(private Occurrences $occurrences) {}

    public function render(Household $household, ?Membership $member = null, bool $includeMeals = true, ?NamedCalendar $namedCalendar = null): string
    {
        $tz = $household->timezone ?: 'America/Chicago';
        $name = $member ? "{$member->name} · {$household->name}" : $household->name;

        $name = $namedCalendar?->name ?? $name;

        $calendar = new VCalendar([
            'PRODID' => '-//Parsonage//Family Calendar//EN',
            'CALSCALE' => 'GREGORIAN',
            'METHOD' => 'PUBLISH',
            'X-WR-CALNAME' => $name,
            'X-WR-TIMEZONE' => $tz,
            'X-PUBLISHED-TTL' => 'PT1H',
        ]);
        $calendar->add('REFRESH-INTERVAL', 'PT1H', ['VALUE' => 'DURATION']);

        $this->addTimezone($calendar, $tz);

        $events = Event::withoutGlobalScopes()
            ->where('household_id', $household->id)
            ->with(['members', 'subscription'])
            ->when($namedCalendar, fn ($q) => $q->where('named_calendar_id', $namedCalendar->id))
            ->when(! $namedCalendar, fn ($q) => $q
                ->whereNotNull('rrule')
                ->orWhereRaw('coalesce(ends_at, starts_at) >= ?', [now()->subDays(60)->format('Y-m-d H:i:s')]))
            ->when($member, fn ($q) => $q->visibleTo($member->id))
            ->orderBy('starts_at')
            ->get();

        foreach ($events as $event) {
            $this->addEvent($calendar, $event, $tz, labelMembers: $member === null);
        }

        if ($includeMeals && ! $namedCalendar) {
            $this->addMeals($calendar, $household, $tz);
        }

        return $calendar->serialize();
    }

    private function addEvent(VCalendar $calendar, Event $event, string $tz, bool $labelMembers): void
    {
        [$start, $end] = $this->occurrences->firstSpan($event, $tz);

        $title = $event->title;
        if ($labelMembers && $event->members->isNotEmpty()) {
            $title .= ' ('.$event->members->pluck('name')->join(', ').')';
        }

        $props = [
            'UID' => "event-{$event->id}@parsonage",
            'DTSTAMP' => ($event->updated_at ?? now())->utc()->toDateTime(),
            'SUMMARY' => $title,
        ];

        $vevent = $calendar->add('VEVENT', $props);

        if ($event->all_day) {
            $vevent->add('DTSTART', $start->format('Ymd'), ['VALUE' => 'DATE']);
            $vevent->add('DTEND', $end->format('Ymd'), ['VALUE' => 'DATE']);
        } else {
            $vevent->add('DTSTART', $start->toDateTimeImmutable());
            if ($end->gt($start)) {
                $vevent->add('DTEND', $end->toDateTimeImmutable());
            }
        }

        if ($event->rrule) {
            $vevent->add('RRULE', $event->rrule);
            foreach ($event->exdates ?? [] as $date) {
                if ($event->all_day) {
                    $vevent->add('EXDATE', str_replace('-', '', $date), ['VALUE' => 'DATE']);
                } else {
                    $skipped = CarbonImmutable::parse($date.' '.$start->format('H:i:s'), $tz);
                    $vevent->add('EXDATE', $skipped->toDateTimeImmutable());
                }
            }
        }

        if ($event->location) {
            $vevent->add('LOCATION', $event->location);
        }
        if ($event->notes) {
            $vevent->add('DESCRIPTION', $event->notes);
        }
        if ($event->kind !== 'event') {
            $vevent->add('CATEGORIES', ucfirst($event->kind));
        }
    }

    /** Meals, and meals out, show as all-day "free" entries so they never block anyone's time. */
    private function addMeals(VCalendar $calendar, Household $household, string $tz): void
    {
        $today = CarbonImmutable::now($tz)->startOfDay();

        $entries = MealPlanEntry::withoutGlobalScopes()
            ->where('household_id', $household->id)
            ->whereBetween('date', [$today->subDays(30)->toDateString(), $today->addDays(60)->toDateString()])
            ->with('recipe')
            ->orderBy('date')
            ->get();

        foreach ($entries as $entry) {
            if ($entry->isOut()) {
                // "Dinner out: Christmas party", or just "Dinner out".
                $summary = ucfirst($entry->meal).' out'.($entry->text ? ': '.$entry->text : '');
            } else {
                $what = $entry->recipe?->name ?? $entry->text;
                if (! $what) {
                    continue;
                }
                $summary = ucfirst($entry->meal).': '.$what;
            }

            $date = CarbonImmutable::parse($entry->date->toDateString());

            $vevent = $calendar->add('VEVENT', [
                'UID' => "meal-{$entry->id}@parsonage",
                'DTSTAMP' => ($entry->updated_at ?? now())->utc()->toDateTime(),
                'SUMMARY' => $summary,
                'TRANSP' => 'TRANSPARENT',
                'CATEGORIES' => 'Meals',
            ]);
            $vevent->add('DTSTART', $date->format('Ymd'), ['VALUE' => 'DATE']);
            $vevent->add('DTEND', $date->addDay()->format('Ymd'), ['VALUE' => 'DATE']);
        }
    }

    /** A VTIMEZONE spelled out from PHP's own transitions, so repeats keep their local time across DST. */
    private function addTimezone(VCalendar $calendar, string $tz): void
    {
        $zone = new DateTimeZone($tz);
        $begin = CarbonImmutable::now()->subYears(2)->startOfYear();
        $end = CarbonImmutable::now()->addYears(10)->endOfYear();

        $vtimezone = $calendar->add('VTIMEZONE', ['TZID' => $tz]);
        $transitions = $zone->getTransitions($begin->getTimestamp(), $end->getTimestamp()) ?: [];

        $previous = array_shift($transitions);
        $previousOffset = $previous['offset'] ?? $zone->getOffset($begin->toDateTime());

        if ($transitions === []) {
            $vtimezone->add('STANDARD', [
                'DTSTART' => '19700101T000000',
                'TZOFFSETFROM' => $this->offset($previousOffset),
                'TZOFFSETTO' => $this->offset($previousOffset),
                'TZNAME' => $previous['abbr'] ?? $tz,
            ]);

            return;
        }

        foreach ($transitions as $transition) {
            $localStart = (new \DateTimeImmutable('@'.$transition['ts']))
                ->setTimezone(new DateTimeZone('UTC'))
                ->modify(($previousOffset >= 0 ? '+' : '-').abs($previousOffset).' seconds');

            $vtimezone->add($transition['isdst'] ? 'DAYLIGHT' : 'STANDARD', [
                'DTSTART' => $localStart->format('Ymd\THis'),
                'TZOFFSETFROM' => $this->offset($previousOffset),
                'TZOFFSETTO' => $this->offset($transition['offset']),
                'TZNAME' => $transition['abbr'],
            ]);

            $previousOffset = $transition['offset'];
        }
    }

    private function offset(int $seconds): string
    {
        $sign = $seconds < 0 ? '-' : '+';
        $seconds = abs($seconds);

        return sprintf('%s%02d%02d', $sign, intdiv($seconds, 3600), intdiv($seconds % 3600, 60));
    }
}
