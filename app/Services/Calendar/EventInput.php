<?php

namespace App\Services\Calendar;

use App\Models\Event;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/** Shared by the app, Claude and Alexa: what someone asked for, as an event's stored columns. */
class EventInput
{
    /**
     * Turns what the app sends into stored columns. Times without an offset are
     * read in the family's time zone ("2026-12-05 18:00" is 6 PM at home).
     */
    public function fill(Event $event, array $data, string $tz): void
    {

        foreach (['title', 'location', 'notes', 'kind'] as $field) {
            if (array_key_exists($field, $data)) {
                $event->{$field} = $data[$field];
            }
        }

        $kind = $event->kind ?? 'event';
        $yearly = in_array($kind, ['birthday', 'anniversary'], true);

        $allDay = array_key_exists('all_day', $data)
            ? (bool) $data['all_day']
            : ($event->exists ? $event->all_day : ($yearly || isset($data['start_date'])));

        $timesChanged = array_intersect_key($data, array_flip(['all_day', 'start_date', 'end_date', 'starts_at', 'ends_at'])) !== [];

        if ($timesChanged || ! $event->exists) {
            if ($allDay) {
                $startDate = $data['start_date']
                    ?? (isset($data['starts_at']) ? CarbonImmutable::parse($data['starts_at'], $tz)->toDateString() : null)
                    ?? ($event->exists ? $event->starts_at->toDateString() : null);

                if (! $startDate) {
                    throw ValidationException::withMessages(['start_date' => 'Pick a day.']);
                }

                $endDate = $data['end_date'] ?? null;
                if ($endDate !== null && $endDate < $startDate) {
                    throw ValidationException::withMessages(['end_date' => 'The last day can\'t be before the first.']);
                }

                $event->all_day = true;
                $event->starts_at = CarbonImmutable::parse($startDate, 'UTC');
                $event->ends_at = $endDate && $endDate > $startDate ? CarbonImmutable::parse($endDate, 'UTC') : null;
            } else {
                $startsAt = isset($data['starts_at'])
                    ? CarbonImmutable::parse($data['starts_at'], $tz)->utc()
                    : ($event->exists && ! $event->all_day ? $event->starts_at : null);

                if (! $startsAt) {
                    throw ValidationException::withMessages(['starts_at' => 'Pick a start time.']);
                }

                $endsAt = array_key_exists('ends_at', $data)
                    ? ($data['ends_at'] ? CarbonImmutable::parse($data['ends_at'], $tz)->utc() : null)
                    : ($event->exists && ! $event->all_day ? $event->ends_at : null);

                if ($endsAt && $endsAt->lt($startsAt)) {
                    throw ValidationException::withMessages(['ends_at' => 'The end can\'t be before the start.']);
                }

                $event->all_day = false;
                $event->starts_at = $startsAt;
                $event->ends_at = $endsAt && $endsAt->gt($startsAt) ? $endsAt : null;
            }
        }

        if (array_key_exists('rrule', $data)) {
            if ($data['rrule'] === null || trim($data['rrule']) === '') {
                $event->rrule = null;
                $event->exdates = null;
            } else {
                $rule = RRule::normalize($data['rrule']);
                if (! $rule) {
                    throw ValidationException::withMessages(['rrule' => 'That repeat rule isn\'t one I understand (daily, weekly, monthly or yearly).']);
                }
                $event->rrule = $rule;
            }
        } elseif (! $event->exists && $yearly) {
            $event->rrule = 'FREQ=YEARLY';
        }
    }
}
