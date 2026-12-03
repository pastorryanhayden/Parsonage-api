<?php

namespace App\Services\Meals;

use App\Models\MealPlanEntry;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Which calendar events land on dinnertime, so a night can be offered as
 * "eating out". Only ever a suggestion: nothing is marked on its own.
 */
class DinnerTime
{
    /** Dinner, in the family's own time zone. */
    public const START = '17:00';

    public const END = '19:00';

    /** A timed event with no end is taken to last this long. */
    public const DEFAULT_MINUTES = 60;

    /**
     * Events at dinnertime on a day whose dinner isn't marked out yet.
     *
     * @param  Collection<int, MealPlanEntry>  $meals  that day's plan entries
     * @param  Collection<int, array<string, mixed>>  $occurrences
     * @return list<array{event_id: int, title: string, starts_at: string}>
     */
    public function suggestions(Collection $meals, Collection $occurrences, string $date, string $tz): array
    {
        $out = $meals->contains(fn (MealPlanEntry $m) => $m->meal === 'dinner' && $m->isOut());

        return $out ? [] : $this->events($occurrences, $date, $tz);
    }

    /**
     * The timed occurrences on a date that overlap dinner, as short summaries.
     *
     * @param  Collection<int, array<string, mixed>>  $occurrences  from Occurrences::between()
     * @return list<array{event_id: int, title: string, starts_at: string}>
     */
    public function events(Collection $occurrences, string $date, string $tz): array
    {
        $from = CarbonImmutable::parse("{$date} ".self::START, $tz);
        $to = CarbonImmutable::parse("{$date} ".self::END, $tz);

        return $occurrences
            ->filter(function (array $o) use ($from, $to) {
                if ($o['all_day'] || ! $o['starts_at']) {
                    return false;
                }

                $start = CarbonImmutable::parse($o['starts_at']);
                $end = $o['ends_at'] ? CarbonImmutable::parse($o['ends_at']) : $start->addMinutes(self::DEFAULT_MINUTES);

                return $start->lt($to) && $end->gt($from);
            })
            ->map(fn (array $o) => [
                'event_id' => $o['event_id'],
                'title' => $o['title'],
                'starts_at' => $o['starts_at'],
            ])
            ->values()
            ->all();
    }
}
