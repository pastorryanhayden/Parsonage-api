<?php

namespace App\Http\Controllers\Api;

use App\Http\Resources\EventResource;
use App\Models\Event;
use App\Services\Calendar\EventInput;
use App\Services\Calendar\Occurrences;
use App\Services\Calendar\RRule;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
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
            'named_calendar_id' => ['nullable', 'integer', $this->calendarRule()],
        ]);

        $start = CarbonImmutable::parse($data['start']);
        $end = CarbonImmutable::parse($data['end']);

        if ($start->diffInDays($end) > 92) {
            throw ValidationException::withMessages(['end' => 'Ask for three months at most.']);
        }

        return response()->json($occurrences->between($start, $end, $this->tz(), $data['member_id'] ?? null, $data['named_calendar_id'] ?? null));
    }

    public function show(Event $event): EventResource
    {
        return new EventResource($event->load('members', 'subscription'));
    }

    public function store(Request $request, EventInput $input): JsonResponse
    {
        $data = $request->validate($this->rules(creating: true));

        $event = DB::transaction(function () use ($data, $input) {
            $event = new Event(['source' => 'app', 'named_calendar_id' => $data['named_calendar_id'] ?? null]);
            $input->fill($event, $data, $this->tz());
            $event->save();
            $event->members()->sync($data['member_ids'] ?? []);

            return $event;
        });

        return (new EventResource($event->load('members', 'subscription')))->response()->setStatusCode(201);
    }

    public function update(Request $request, Event $event, EventInput $input): EventResource
    {
        $this->ensureEditable($event);

        $data = $request->validate($this->rules(creating: false));

        DB::transaction(function () use ($event, $data, $input) {
            $input->fill($event, $data, $this->tz());
            $event->fill(Arr::only($data, ['named_calendar_id']));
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
            'named_calendar_id' => ['nullable', 'integer', $this->calendarRule()],
            'member_ids' => ['sometimes', 'nullable', 'array'],
            'member_ids.*' => ['integer', $this->memberRule()],
        ];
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

    private function calendarRule(): Exists
    {
        return Rule::exists('named_calendars', 'id')->where('household_id', $this->household()->id);
    }

    private function tz(): string
    {
        return $this->household()->timezone ?: 'America/Chicago';
    }
}
