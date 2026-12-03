<?php

namespace App\Http\Controllers\Api;

use App\Http\Resources\MealPlanEntryResource;
use App\Models\MealPlanEntry;
use App\Services\Calendar\Occurrences;
use App\Services\Meals\DinnerTime;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class WeekController extends ApiController
{
    /** The home screen: each day's events and dinner together, plus events at dinnertime. ?start=2026-12-06&days=7&member_id=3 */
    public function __invoke(Request $request, Occurrences $occurrences, DinnerTime $dinner): JsonResponse
    {
        $tz = $this->household()->timezone ?: 'America/Chicago';

        $data = $request->validate([
            'start' => ['nullable', 'date_format:Y-m-d'],
            'days' => ['nullable', 'integer', 'min:1', 'max:42'],
            'member_id' => ['nullable', 'integer', Rule::exists('memberships', 'id')->where('household_id', $this->household()->id)],
        ]);

        $start = CarbonImmutable::parse($data['start'] ?? CarbonImmutable::now($tz)->toDateString());
        $end = $start->addDays(($data['days'] ?? 7) - 1);

        $events = $occurrences->between($start, $end, $tz, $data['member_id'] ?? null);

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
                'meals' => MealPlanEntryResource::collection($dayMeals),
                'dinner_events' => $dinner->suggestions($dayMeals, $events, $date, $tz),
            ];
        }

        return response()->json(['start' => $start->toDateString(), 'end' => $end->toDateString(), 'timezone' => $tz, 'days' => $days]);
    }
}
