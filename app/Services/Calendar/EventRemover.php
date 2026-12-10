<?php

namespace App\Services\Calendar;

use App\Models\Event;
use Carbon\CarbonImmutable;

/**
 * Takes an event off the calendar. A repeating event can lose just one day
 * (skipped), every day from one onward (the series ends), or all of it.
 * Reminder choices for the event go with it (the table cascades).
 */
class EventRemover
{
    public function __construct(private Occurrences $occurrences) {}

    /**
     * @param  string|null  $date  the day (Y-m-d, family time) a repeat starts on; null means the whole event
     * @return 'deleted'|'skipped'|'ended'
     */
    public function remove(Event $event, ?string $date, bool $following, string $tz): string
    {
        if (! $event->rrule || $date === null) {
            $event->delete();

            return 'deleted';
        }

        if ($following) {
            [$first] = $this->occurrences->firstSpan($event, $tz);

            if ($date <= $first->toDateString()) {
                $event->delete();

                return 'deleted';
            }

            $lastDay = CarbonImmutable::parse($date, $tz)->subDay();
            $until = $event->all_day
                ? $lastDay->format('Ymd')
                : $lastDay->endOfDay()->utc()->format('Ymd\THis\Z');

            $event->rrule = RRule::withUntil($event->rrule, $until);
            $event->exdates = array_values(array_filter($event->exdates ?? [], fn ($d) => $d < $date)) ?: null;
            $event->save();

            return 'ended';
        }

        $event->exdates = array_values(array_unique([...($event->exdates ?? []), $date]));
        $event->save();

        return 'skipped';
    }
}
