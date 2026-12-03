<?php

namespace App\Http\Controllers\Api;

use App\Http\Resources\MealPlanEntryResource;
use App\Models\GroceryList;
use App\Models\MealPlanEntry;
use App\Services\Calendar\Occurrences;
use App\Services\ListBuilder;
use App\Services\Meals\DinnerTime;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class MealPlanController extends ApiController
{
    /**
     * The week view: ?start=2026-12-06&days=7 (defaults to today, 7 days).
     * Each day also lists calendar events at dinnertime, unless that night
     * is already marked out, so the app can offer to mark it.
     */
    public function index(Request $request, Occurrences $occurrences, DinnerTime $dinner): JsonResponse
    {
        $tz = $this->household()->timezone ?: 'America/Chicago';

        $data = $request->validate([
            'start' => ['nullable', 'date_format:Y-m-d'],
            'days' => ['nullable', 'integer', 'min:1', 'max:42'],
        ]);

        $start = CarbonImmutable::parse($data['start'] ?? CarbonImmutable::now($tz)->toDateString());
        $end = $start->addDays(($data['days'] ?? 7) - 1);

        $entries = MealPlanEntry::query()
            ->whereBetween('date', [$start->toDateString(), $end->toDateString()])
            ->with('recipe')
            ->orderBy('date')
            ->get()
            ->groupBy(fn ($e) => $e->date->toDateString());

        $events = $occurrences->between($start, $end, $tz);

        $days = [];
        for ($day = $start; $day->lte($end); $day = $day->addDay()) {
            $date = $day->toDateString();
            $meals = $entries->get($date, collect())->values();
            $days[] = [
                'date' => $date,
                'weekday' => $day->format('l'),
                'meals' => MealPlanEntryResource::collection($meals),
                'dinner_events' => $dinner->suggestions($meals, $events, $date, $tz),
            ];
        }

        return response()->json(['start' => $start->toDateString(), 'end' => $end->toDateString(), 'days' => $days]);
    }

    /**
     * Fill or swap a night: a recipe, free text like "leftovers", or
     * kind=out for no meal at home, with an optional note like "Christmas party".
     */
    public function upsert(Request $request, string $date): MealPlanEntryResource
    {
        $request->merge(['date' => $date]);
        $out = $request->input('kind') === MealPlanEntry::KIND_OUT;

        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
            'meal' => ['nullable', Rule::in(['dinner', 'lunch', 'breakfast'])],
            'kind' => ['nullable', Rule::in([MealPlanEntry::KIND_MEAL, MealPlanEntry::KIND_OUT])],
            'recipe_id' => ['nullable', Rule::requiredIf(! $out && ! $request->filled('text')), 'integer', Rule::exists('recipes', 'id')->where('household_id', $this->household()->id)],
            'text' => ['nullable', Rule::requiredIf(! $out && ! $request->filled('recipe_id')), 'string', 'max:150'],
            'servings' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $entry = MealPlanEntry::query()->updateOrCreate(
            ['household_id' => $this->household()->id, 'date' => $data['date'], 'meal' => $data['meal'] ?? 'dinner'],
            [
                'kind' => $out ? MealPlanEntry::KIND_OUT : MealPlanEntry::KIND_MEAL,
                // A night out has no recipe to shop for; its text is just a note.
                'recipe_id' => $out ? null : ($data['recipe_id'] ?? null),
                'text' => isset($data['text']) ? trim($data['text']) : null,
                'servings' => $out ? null : ($data['servings'] ?? null),
            ],
        );

        return new MealPlanEntryResource($entry->load('recipe'));
    }

    public function destroy(Request $request, string $date): JsonResponse
    {
        MealPlanEntry::query()
            ->whereDate('date', $date)
            ->where('meal', $request->query('meal', 'dinner'))
            ->delete();

        return response()->json(null, 204);
    }

    /** "Build my list" for a date range, onto the Groceries list unless another is named. */
    public function buildList(Request $request, ListBuilder $builder): JsonResponse
    {
        $data = $request->validate([
            'start' => ['required', 'date_format:Y-m-d'],
            'end' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:start'],
            'list_id' => ['nullable', 'integer', Rule::exists('lists', 'id')->where('household_id', $this->household()->id)],
        ]);

        $start = CarbonImmutable::parse($data['start']);
        $end = isset($data['end']) ? CarbonImmutable::parse($data['end']) : $start->addDays(6);

        $list = isset($data['list_id'])
            ? GroceryList::query()->findOrFail($data['list_id'])
            : GroceryList::query()->open()->where('kind', 'groceries')->orderBy('id')->first()
                ?? GroceryList::create(['name' => 'Groceries', 'kind' => 'groceries']);

        $result = $builder->build($list, $start, $end, $this->member());

        return response()->json(['list_id' => $list->id] + $result);
    }
}
