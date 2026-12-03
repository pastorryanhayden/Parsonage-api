<?php

namespace App\Services\Calendar;

use App\Http\Resources\MealPlanEntryResource;
use App\Models\MealPlanEntry;
use App\Services\Meals\DinnerTime;
use App\Support\CurrentHousehold;
use Carbon\CarbonImmutable;

/** Each day's events and meals together, for the current family, plus events at dinnertime. */
class WeekView
{
    public function __construct(private Occurrences $occurrences, private CurrentHousehold $current, private DinnerTime $dinner) {}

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
            $dayMeals = $meals->get($date, collect())->values();

            $days[] = [
                'date' => $date,
                'weekday' => $day->format('l'),
                'events' => $events->filter(fn ($o) => $o['date'] <= $date && $o['end_date'] >= $date)->values(),
                'meals' => MealPlanEntryResource::collection($dayMeals)->resolve(),
                'dinner_events' => $this->dinner->suggestions($dayMeals, $events, $date, $tz),
            ];
        }

        return ['start' => $start->toDateString(), 'end' => $end->toDateString(), 'timezone' => $tz, 'days' => $days];
    }
}
