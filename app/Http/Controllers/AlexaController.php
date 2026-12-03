<?php

namespace App\Http\Controllers;

use App\Models\ListItem;
use App\Models\MealPlanEntry;
use App\Models\Store;
use App\Services\Calendar\WeekView;
use App\Services\QuickAdd;
use App\Support\CurrentHousehold;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;

/**
 * The private Alexa skill. Each request is already checked as Amazon's and
 * tied to one family by the secret link; this turns an intent into words.
 */
class AlexaController extends Controller
{
    private const HELP = 'You can say, add milk and eggs. Or ask, what\'s on the Walmart list, what\'s for dinner tomorrow, or what\'s on the calendar this weekend.';

    public function __construct(
        private CurrentHousehold $current,
        private QuickAdd $quickAdd,
        private WeekView $week,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        $type = $request->json('request.type');

        if ($type === 'SessionEndedRequest') {
            return response()->json(['version' => '1.0', 'response' => (object) []]);
        }

        if ($type === 'LaunchRequest') {
            return $this->ask('Parsonage here. What do you need?', self::HELP);
        }

        if ($type !== 'IntentRequest') {
            return $this->say('Sorry, I can\'t do that one yet.');
        }

        $slots = collect($request->json('request.intent.slots', []))
            ->map(fn ($slot) => $this->slotValue($slot))
            ->filter(fn ($value) => $value !== null && $value !== '');

        return match ($request->json('request.intent.name')) {
            'AddItemIntent' => $this->addItems((string) $slots->get('item')),
            'ReadListIntent' => $this->readList($slots->get('store')),
            'WhatsForDinnerIntent' => $this->dinner($slots->get('date')),
            'CalendarIntent' => $this->calendar($slots->get('date')),
            'AMAZON.HelpIntent' => $this->ask(self::HELP, 'What would you like?'),
            'AMAZON.StopIntent', 'AMAZON.CancelIntent', 'AMAZON.NavigateHomeIntent' => $this->say('Okay.'),
            default => $this->ask('Sorry, I didn\'t catch that. '.self::HELP, 'What would you like?'),
        };
    }

    private function addItems(string $spoken): JsonResponse
    {
        $names = $this->quickAdd->split($spoken);
        if (! $names) {
            return $this->ask('What should I add?', 'Say the items to add, like milk and eggs.');
        }

        $list = $this->quickAdd->groceries();
        $added = [];
        $already = [];

        foreach (array_slice($names, 0, 20) as $name) {
            [$row, $wasThere] = $this->quickAdd->add($list, $name, $this->current->membership(), 'alexa');
            $wasThere ? $already[] = $row->groceryItem->name : $added[] = $row->groceryItem->name;
        }

        $speech = [];
        if ($added) {
            $speech[] = 'Added '.$this->join($added).'.';
        }
        if ($already) {
            $speech[] = ucfirst($this->join($already)).(count($already) === 1 ? ' was' : ' were').' already on the list.';
        }

        return $this->say(implode(' ', $speech));
    }

    private function readList(?string $storeName): JsonResponse
    {
        $store = null;
        if ($storeName) {
            $store = Store::query()->whereRaw('lower(name) = ?', [mb_strtolower($storeName)])->first();
            if (! $store) {
                $stores = Store::query()->orderBy('sort')->pluck('name')->all();

                return $this->say("I don't know a store called {$storeName}. Your stores are ".$this->join($stores).'.');
            }
        }

        $items = ListItem::query()
            ->whereHas('list', fn ($q) => $q->whereNull('archived_at'))
            ->where('status', 'needed')
            ->when($store, fn ($q) => $q->where(fn ($w) => $w->where('store_id', $store->id)->orWhereNull('store_id')))
            ->with(['groceryItem', 'store'])
            ->orderBy('id')
            ->get();

        if ($items->isEmpty()) {
            return $this->say($store ? "Nothing on the {$store->name} list." : 'The list is empty.');
        }

        $groups = $items->groupBy(fn (ListItem $i) => $i->store?->name ?? '');
        $parts = $groups->sortKeysUsing(fn ($a, $b) => ($a === '') <=> ($b === '') ?: strcmp($a, $b))
            ->map(function (Collection $group, string $name) use ($groups) {
                $things = $this->join($group->map(fn (ListItem $i) => $i->groceryItem->name)->unique()->all());

                if ($groups->count() === 1 && $name === '') {
                    return $things.'.';
                }

                return ($name === '' ? 'From either store: ' : "At {$name}: ").$things.'.';
            });

        $count = $items->count();

        return $this->say(($count === 1 ? 'One thing' : "{$count} things").' on the list. '.$parts->join(' '));
    }

    private function dinner(?string $date): JsonResponse
    {
        [$start, $days, $label] = $this->range($date, maxDays: 7);
        $result = $this->week->days($start, $days);

        $meals = collect($result['days'])->map(fn (array $day) => collect($day['meals'])->firstWhere('meal', 'dinner'));
        $dinners = $meals->map(fn (?array $meal) => $meal ? MealPlanEntry::describe($meal) : null);

        if ($days === 1) {
            $dinner = $dinners->first();
            $meal = $meals->first();

            if ($meal && $meal['kind'] === MealPlanEntry::KIND_OUT) {
                return $this->say("You're eating out for dinner {$label}".($meal['text'] ? ": {$meal['text']}." : '.'));
            }

            return $this->say($dinner ? "Dinner {$label} is {$dinner}." : "Nothing is planned for dinner {$label}.");
        }

        $lines = collect($result['days'])->map(fn ($day, $i) => $dinners[$i] ? "{$day['weekday']}, {$dinners[$i]}." : null)->filter();

        return $this->say($lines->isEmpty() ? "No dinners are planned for {$label}." : "Dinners {$label}: ".$lines->join(' '));
    }

    private function calendar(?string $date): JsonResponse
    {
        [$start, $days, $label] = $this->range($date, maxDays: 7);
        $result = $this->week->days($start, $days);

        $lines = collect($result['days'])->map(function (array $day) use ($days) {
            $events = $day['events']->map(function ($e) use ($day) {
                if ($e['all_day'] || ! str_starts_with(CarbonImmutable::parse($e['starts_at'])->toDateString(), $day['date'])) {
                    return $e['title'];
                }

                $at = CarbonImmutable::parse($e['starts_at']);

                return $e['title'].' at '.$at->format($at->minute ? 'g:i A' : 'g A');
            });

            if ($events->isEmpty()) {
                return null;
            }

            return ($days > 1 ? $day['weekday'].': ' : '').$this->join($events->all()).'.';
        })->filter();

        if ($lines->isEmpty()) {
            return $this->say("Nothing is on the calendar {$label}.");
        }

        return $this->say(($days > 1 ? "On the calendar {$label}. " : ucfirst($label).': ').$lines->join(' '));
    }

    /**
     * Alexa's AMAZON.DATE: a day (2026-12-04), a week (2026-W49), a weekend
     * (2026-W49-WE), or nothing for today.
     *
     * @return array{0: CarbonImmutable, 1: int, 2: string}
     */
    private function range(?string $date, int $maxDays): array
    {
        $today = $this->week->today();

        if ($date && preg_match('/^(\d{4})-W(\d{1,2})(-WE)?$/', $date, $m)) {
            $monday = $today->setISODate((int) $m[1], (int) $m[2])->startOfDay();

            return isset($m[3])
                ? [$monday->addDays(5), 2, 'this weekend']
                : [$monday, min(7, $maxDays), $monday->isSameWeek($today) ? 'this week' : 'that week'];
        }

        $day = $date && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) ? CarbonImmutable::parse($date) : $today;

        $label = match ((int) $today->diffInDays($day, false)) {
            0 => 'today',
            1 => 'tomorrow',
            -1 => 'yesterday',
            default => 'on '.$day->format('l, F j'),
        };

        return [$day, 1, $label];
    }

    /** The spoken value, or the matched value when Alexa resolved a synonym. */
    private function slotValue(mixed $slot): ?string
    {
        $resolved = Arr::get($slot, 'resolutions.resolutionsPerAuthority.0');
        if (Arr::get($resolved, 'status.code') === 'ER_SUCCESS_MATCH') {
            return Arr::get($resolved, 'values.0.value.name');
        }

        return Arr::get($slot, 'value');
    }

    /** @param  list<string>  $things */
    private function join(array $things): string
    {
        $things = array_values($things);

        return count($things) < 3
            ? implode(' and ', $things)
            : implode(', ', array_slice($things, 0, -1)).' and '.end($things);
    }

    private function say(string $speech): JsonResponse
    {
        return response()->json(['version' => '1.0', 'response' => [
            'outputSpeech' => ['type' => 'PlainText', 'text' => $speech],
            'shouldEndSession' => true,
        ]]);
    }

    private function ask(string $speech, string $reprompt): JsonResponse
    {
        return response()->json(['version' => '1.0', 'response' => [
            'outputSpeech' => ['type' => 'PlainText', 'text' => $speech],
            'reprompt' => ['outputSpeech' => ['type' => 'PlainText', 'text' => $reprompt]],
            'shouldEndSession' => false,
        ]]);
    }
}
