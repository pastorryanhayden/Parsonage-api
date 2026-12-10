<?php

namespace App\Mcp\Tools;

use App\Models\MealPlanEntry;
use App\Models\Membership;
use App\Services\Calendar\WeekView;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
#[Description('The family\'s calendar and dinners, day by day. Times are in the family\'s time zone. Use it for "what\'s on this week", "what\'s for dinner Thursday" or "when is Molly\'s game".')]
class GetWeek extends FamilyTool
{
    public function handle(Request $request, WeekView $week): Response
    {
        $data = $request->validate([
            'start' => ['nullable', 'date_format:Y-m-d'],
            'days' => ['nullable', 'integer', 'min:1', 'max:31'],
            'person' => ['nullable', 'string', 'max:100'],
        ]);

        $memberId = isset($data['person']) ? $this->person($data['person'])->id : null;

        $start = isset($data['start']) ? CarbonImmutable::parse($data['start']) : $this->today();
        $result = $week->days($start, $data['days'] ?? 7, $memberId);

        $result['days'] = array_map(fn ($day) => [
            'date' => $day['date'],
            'weekday' => $day['weekday'],
            'dinner' => collect($day['meals'])->map(fn ($m) => ($m['meal'] === 'dinner' ? '' : $m['meal'].': ').MealPlanEntry::describe($m))->join('; ') ?: null,
            'events' => $day['events']->map(fn ($e) => array_filter([
                'title' => $e['title'],
                'time' => $e['all_day'] ? 'all day' : CarbonImmutable::parse($e['starts_at'])->format('g:i A')
                    .($e['ends_at'] ? ' to '.CarbonImmutable::parse($e['ends_at'])->format('g:i A') : ''),
                'for' => $e['member_ids'] ? $this->names($e['member_ids']) : 'whole family',
                'location' => $e['location'],
                'from_calendar' => $e['calendar'],
                'repeats' => $e['repeats'],
                'read_only' => $e['read_only'],
                'event_id' => $e['event_id'],
            ]))->all(),
        ], $result['days']);

        return Response::json($result);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'start' => $schema->string()->description('First day, YYYY-MM-DD. Defaults to today.'),
            'days' => $schema->integer()->description('How many days, 1 to 31. Defaults to 7.'),
            'person' => $schema->string()->description('Only this family member\'s events (plus whole-family ones).'),
        ];
    }

    /** @param  list<int>  $ids */
    private function names(array $ids): string
    {
        return Membership::query()->whereIn('id', $ids)->pluck('name')->join(', ');
    }
}
