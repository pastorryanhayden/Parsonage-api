<?php

namespace App\Services\Calendar;

use App\Http\Resources\MealPlanEntryResource;
use App\Models\MealPlanEntry;
use App\Support\CurrentHousehold;
use Carbon\CarbonImmutable;

/** Each day's events and dinner together, for the current family. */
class WeekView
{
    public function __construct(private Occurrences $occurrences, private CurrentHousehold $current) {}

    public function timezone(): string
    {
        return $this->current->household()->timezone ?: 'America/Chicago';
    }

    public function today(): CarbonImmutable
    {
        return CarbonImmutable::parse(CarbonImmutable::now($this->timezone())->toDateString());
    }

    /** @return array{start: string, end: string, timezone: string, days: list<array<string, mixed>>} */
    public function days(CarbonImmutable $start, int $count = 7, ?int $memberId = null): array
    {
        $tz = $this->timezone();
        $end = $start->addDays($count - 1);

        $events = $this->occurrences->between($start, $end, $tz, $memberId);

        $meals = MealPlanEntry::query()
            ->whereBetween('date', [$start->toDateString(), $end->toDateString()])
            ->with('recipe')
            ->get()
            ->groupBy(fn ($e) => $e->date->toDateString());

        $days = [];
        for ($day = $start; $day->lte($end); $day = $day->addDay()) {
            $date = $day->toDateString();

            $days[] = [
                'date' => $date,
                'weekday' => $day->format('l'),
                'events' => $events->filter(fn ($o) => $o['date'] <= $date && $o['end_date'] >= $date)->values(),
                'meals' => MealPlanEntryResource::collection($meals->get($date, collect())->values())->resolve(),
            ];
        }

        return ['start' => $start->toDateString(), 'end' => $end->toDateString(), 'timezone' => $tz, 'days' => $days];
    }
}
