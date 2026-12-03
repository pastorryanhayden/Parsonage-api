<?php

namespace App\Services\Calendar\Sync;

use App\Models\CalendarSubscription;
use App\Models\Event;
use App\Services\Calendar\RRule;
use Carbon\CarbonImmutable;
use DateTimeZone;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Sabre\VObject\Component\VCalendar;
use Sabre\VObject\Component\VEvent;
use Sabre\VObject\Reader;
use Throwable;

/** Pulls an outside calendar into the family's, as read-only events. */
class CalendarSync
{
    public const MAX_EVENTS = 5000;

    /** One-off events that ended longer ago than this aren't kept. */
    public const KEEP_PAST_DAYS = 90;

    public function __construct(private SafeFetcher $fetcher) {}

    /**
     * @return array{events: int, removed: int}
     *
     * @throws CalendarSyncFailed
     */
    public function sync(CalendarSubscription $subscription): array
    {
        try {
            return $this->syncFrom($subscription, $this->fetcher->get($subscription->url));
        } catch (CalendarSyncFailed $e) {
            $subscription->forceFill(['last_error' => $e->getMessage()])->save();

            throw $e;
        }
    }

    /**
     * Imports calendar text that was already fetched and marks the subscription synced.
     *
     * @return array{events: int, removed: int}
     */
    public function syncFrom(CalendarSubscription $subscription, string $ics): array
    {
        $result = $this->import($subscription, $ics);

        $subscription->forceFill(['last_synced_at' => now(), 'last_error' => null])->save();

        return $result;
    }

    /** @return array{events: int, removed: int} */
    public function import(CalendarSubscription $subscription, string $ics): array
    {
        $tz = $subscription->household()->withoutGlobalScopes()->value('timezone') ?: 'America/Chicago';
        ['rows' => $rows] = $this->parse($ics, $tz, recentOnly: true);

        return DB::transaction(function () use ($subscription, $rows) {
            foreach ($rows as $key => $row) {
                Event::withoutGlobalScopes()->updateOrCreate(
                    ['calendar_subscription_id' => $subscription->id, 'external_uid' => $key],
                    [
                        'household_id' => $subscription->household_id,
                        'title' => $row['title'],
                        'starts_at' => $row['starts_at'],
                        'ends_at' => $row['ends_at'],
                        'all_day' => $row['all_day'],
                        'rrule' => $row['rrule'],
                        'exdates' => $row['exdates'] ?: null,
                        'location' => $row['location'],
                        'notes' => $row['notes'],
                        'kind' => 'event',
                        'source' => 'feed',
                    ],
                );
            }

            $removed = Event::withoutGlobalScopes()
                ->where('calendar_subscription_id', $subscription->id)
                ->when($rows !== [], fn ($q) => $q->whereNotIn('external_uid', array_keys($rows)))
                ->delete();

            return ['events' => count($rows), 'removed' => $removed];
        });
    }

    public function parse(string $ics, string $tz, bool $recentOnly = false): array
    {
        $zone = new DateTimeZone($tz);

        try {
            $calendar = Reader::read($ics, Reader::OPTION_FORGIVING | Reader::OPTION_IGNORE_INVALID_LINES);
        } catch (Throwable) {
            throw new CalendarSyncFailed("That link didn't return a calendar.");
        }

        if (! $calendar instanceof VCalendar) {
            throw new CalendarSyncFailed("That link didn't return a calendar.");
        }

        $rows = [];
        $overrides = [];
        $cutoff = CarbonImmutable::now()->subDays(self::KEEP_PAST_DAYS);

        foreach ($calendar->select('VEVENT') as $vevent) {

            $row = $this->row($vevent, $zone);
            if ($row === null) {
                continue;
            }

            if ($row['recurrence_date']) {
                $overrides[$row['uid']][] = $row['recurrence_date'];
            }

            if ($row['status'] === 'CANCELLED') {
                continue;
            }

            $lastMoment = $row['ends_at'] ?? $row['starts_at'];
            if ($recentOnly && ! $row['rrule'] && $lastMoment->lt($cutoff)) {
                continue;
            }

            if (count($rows) >= self::MAX_EVENTS) {
                if ($recentOnly) {
                    break;
                }

                throw new CalendarSyncFailed('This calendar has more than '.self::MAX_EVENTS.' events. Split it into smaller files before importing.');
            }

            $rows[$row['key']] = $row;
        }

        foreach ($rows as &$row) {
            if ($row['rrule'] && isset($overrides[$row['uid']])) {
                $row['exdates'] = array_values(array_unique([...$row['exdates'], ...$overrides[$row['uid']]]));
            }
        }

        return ['name' => trim((string) $calendar->{'X-WR-CALNAME'}), 'rows' => $rows];
    }

    /** @return array<string, mixed>|null */
    private function row(VEvent $vevent, DateTimeZone $zone): ?array
    {
        if (! isset($vevent->DTSTART)) {
            return null;
        }

        try {
            $dtstart = $vevent->DTSTART;
            $allDay = ! $dtstart->hasTime();
            $start = $dtstart->getDateTime($zone);

            if (isset($vevent->DTEND)) {
                $end = $vevent->DTEND->getDateTime($zone);
            } elseif (isset($vevent->DURATION)) {
                $end = $start->add($vevent->DURATION->getDateInterval());
            } else {
                $end = $allDay ? $start->modify('+1 day') : $start;
            }
        } catch (Throwable) {
            return null;
        }

        $uid = isset($vevent->UID) ? (string) $vevent->UID : sha1((string) $vevent->SUMMARY.$start->format(DATE_ATOM));

        $recurrenceDate = null;
        if (isset($vevent->{'RECURRENCE-ID'})) {
            try {
                $recurrenceDate = $vevent->{'RECURRENCE-ID'}->getDateTime($zone)->format('Y-m-d');
            } catch (Throwable) {
                return null;
            }
        }

        $key = $recurrenceDate ? "{$uid}#{$recurrenceDate}" : $uid;
        if (strlen($key) > 190) {
            $key = sha1($key);
        }

        $rrule = $recurrenceDate === null && isset($vevent->RRULE) ? RRule::normalize((string) $vevent->RRULE) : null;

        $exdates = [];
        if ($rrule) {
            foreach ($vevent->select('EXDATE') as $exdate) {
                try {
                    foreach ($exdate->getDateTimes($zone) as $skipped) {
                        $exdates[] = $skipped->format('Y-m-d');
                    }
                } catch (Throwable) {
                    // An EXDATE we can't read just means that one date shows anyway.
                }
            }
        }

        if ($allDay) {
            $first = CarbonImmutable::parse($start->format('Y-m-d'), 'UTC');
            $last = CarbonImmutable::parse($end->format('Y-m-d'), 'UTC')->subDay();
            $startsAt = $first;
            $endsAt = $last->gt($first) ? $last : null;
        } else {
            $startsAt = CarbonImmutable::instance($start)->utc();
            $endsAt = $end > $start ? CarbonImmutable::instance($end)->utc() : null;
        }

        return [
            'uid' => $uid,
            'key' => $key,
            'recurrence_date' => $recurrenceDate,
            'status' => isset($vevent->STATUS) ? strtoupper((string) $vevent->STATUS) : null,
            'title' => Str::limit(trim((string) ($vevent->SUMMARY ?? '')) ?: 'Busy', 250, ''),
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
            'all_day' => $allDay,
            'rrule' => $rrule,
            'exdates' => array_values(array_unique($exdates)),
            'location' => isset($vevent->LOCATION) ? Str::limit((string) $vevent->LOCATION, 250, '') ?: null : null,
            'notes' => isset($vevent->DESCRIPTION) ? Str::limit((string) $vevent->DESCRIPTION, 5000, '') ?: null : null,
        ];
    }
}
