<?php

namespace App\Http\Controllers\Api;

use App\Http\Resources\EventResource;
use App\Models\Event;
use App\Services\Calendar\Occurrences;
use App\Services\Calendar\RRule;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;
use Illuminate\Validation\ValidationException;

class EventController extends ApiController
{
    /** What's on between two dates: ?start=2026-12-01&end=2026-12-31&member_id=3 (repeats expanded). */
    public function index(Request $request, Occurrences $occurrences): JsonResponse
    {
        $data = $request->validate([
            'start' => ['required', 'date_format:Y-m-d'],
            'end' => ['required', 'date_format:Y-m-d', 'after_or_equal:start'],
            'member_id' => ['nullable', 'integer', $this->memberRule()],
        ]);

        $start = CarbonImmutable::parse($data['start']);
        $end = CarbonImmutable::parse($data['end']);

        if ($start->diffInDays($end) > 92) {
            throw ValidationException::withMessages(['end' => 'Ask for three months at most.']);
        }

        return response()->json($occurrences->between($start, $end, $this->tz(), $data['member_id'] ?? null));
    }

    public function show(Event $event): EventResource
    {
        return new EventResource($event->load('members', 'subscription'));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate($this->rules(creating: true));

        $event = DB::transaction(function () use ($data) {
            $event = new Event(['source' => 'app']);
            $this->fill($event, $data);
            $event->save();
            $event->members()->sync($data['member_ids'] ?? []);

            return $event;
        });

        return (new EventResource($event->load('members', 'subscription')))->response()->setStatusCode(201);
    }

    public function update(Request $request, Event $event): EventResource
    {
        $this->ensureEditable($event);

        $data = $request->validate($this->rules(creating: false));

        DB::transaction(function () use ($event, $data) {
            $this->fill($event, $data);
            $event->save();

            if (array_key_exists('member_ids', $data)) {
                $event->members()->sync($data['member_ids'] ?? []);
            }
        });

        return new EventResource($event->load('members', 'subscription'));
    }

    /**
     * Delete the event. For a repeating one, ?date=2026-12-14 skips just that day,
     * and adding &following=1 ends the series before that day.
     */
    public function destroy(Request $request, Event $event, Occurrences $occurrences): JsonResponse
    {
        $this->ensureEditable($event);

        $data = $request->validate([
            'date' => ['nullable', 'date_format:Y-m-d'],
            'following' => ['nullable', 'boolean'],
        ]);

        if (! $event->rrule || empty($data['date'])) {
            $event->delete();

            return response()->json(null, 204);
        }

        $tz = $this->tz();
        [$first] = $occurrences->firstSpan($event, $tz);

        if ($request->boolean('following')) {
            if ($data['date'] <= $first->toDateString()) {
                $event->delete();

                return response()->json(null, 204);
            }

            $lastDay = CarbonImmutable::parse($data['date'], $tz)->subDay();
            $until = $event->all_day
                ? $lastDay->format('Ymd')
                : $lastDay->endOfDay()->utc()->format('Ymd\THis\Z');

            $event->rrule = RRule::withUntil($event->rrule, $until);
            $event->exdates = array_values(array_filter($event->exdates ?? [], fn ($d) => $d < $data['date'])) ?: null;
        } else {
            $event->exdates = array_values(array_unique([...($event->exdates ?? []), $data['date']]));
        }

        $event->save();

        return response()->json(null, 204);
    }

    /** @return array<string, mixed> */
    private function rules(bool $creating): array
    {
        $required = $creating ? 'required' : 'sometimes';

        return [
            'title' => [$required, 'string', 'max:255'],
            'all_day' => ['sometimes', 'boolean'],
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'date_format:Y-m-d'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date'],
            'rrule' => ['nullable', 'string', 'max:255'],
            'location' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'kind' => ['sometimes', Rule::in(Event::KINDS)],
            'member_ids' => ['sometimes', 'nullable', 'array'],
            'member_ids.*' => ['integer', $this->memberRule()],
        ];
    }

    /**
     * Turns what the app sends into stored columns. Times without an offset are
     * read in the family's time zone ("2026-12-05 18:00" is 6 PM at home).
     */
    private function fill(Event $event, array $data): void
    {
        $tz = $this->tz();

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

    private function ensureEditable(Event $event): void
    {
        if ($event->isReadOnly()) {
            $name = $event->subscription?->name ?? 'another calendar';
            abort(422, "This comes from {$name}, so change it there.");
        }
    }

    private function memberRule(): Exists
    {
        return Rule::exists('memberships', 'id')->where('household_id', $this->household()->id);
    }

    private function tz(): string
    {
        return $this->household()->timezone ?: 'America/Chicago';
    }
}
