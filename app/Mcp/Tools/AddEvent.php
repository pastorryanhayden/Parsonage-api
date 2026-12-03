<?php

namespace App\Mcp\Tools;

use App\Models\Event;
use App\Services\Calendar\EventInput;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\DB;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;

#[Description('Add an event to the family calendar. Give starts_at for a timed event ("2026-12-05 18:00", read in the family\'s time zone) or start_date for an all-day one. Name the family members it\'s for, or leave people empty for the whole family. Repeats use an RFC 5545 rule like "FREQ=WEEKLY;BYDAY=TU".')]
class AddEvent extends FamilyTool
{
    public function handle(Request $request, EventInput $input): Response
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'starts_at' => ['nullable', 'date', 'required_without:start_date'],
            'ends_at' => ['nullable', 'date'],
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'date_format:Y-m-d'],
            'repeat' => ['nullable', 'string', 'max:255'],
            'people' => ['nullable', 'array'],
            'people.*' => ['string', 'max:100'],
            'location' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'kind' => ['nullable', 'in:event,birthday,anniversary'],
        ]);

        $memberIds = collect($data['people'] ?? [])->map(fn ($name) => $this->person($name)->id)->unique()->values()->all();

        $fields = collect($data)->except(['people', 'repeat'])->filter(fn ($v) => $v !== null)->all();
        if (isset($data['repeat'])) {
            $fields['rrule'] = $data['repeat'];
        }

        $event = DB::transaction(function () use ($fields, $memberIds, $input) {
            $event = new Event(['source' => 'claude']);
            $input->fill($event, $fields, $this->tz());
            $event->save();
            $event->members()->sync($memberIds);

            return $event;
        });

        $when = $event->all_day
            ? $event->starts_at->toDateString().($event->ends_at ? ' to '.$event->ends_at->toDateString() : '').' (all day)'
            : CarbonImmutable::instance($event->starts_at)->setTimezone($this->tz())->format('l, F j, Y \a\t g:i A');

        return Response::json([
            'added' => $event->title,
            'when' => $when,
            'repeats' => $event->rrule,
            'for' => $memberIds ? collect($data['people'])->join(', ') : 'whole family',
            'event_id' => $event->id,
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'title' => $schema->string()->required(),
            'starts_at' => $schema->string()->description('Local date and time, e.g. "2026-12-05 18:00".'),
            'ends_at' => $schema->string()->description('Local date and time it ends.'),
            'start_date' => $schema->string()->description('For an all-day event, YYYY-MM-DD.'),
            'end_date' => $schema->string()->description('Last day of a multi-day all-day event, YYYY-MM-DD.'),
            'repeat' => $schema->string()->description('RFC 5545 rule, e.g. "FREQ=WEEKLY;BYDAY=TU" or "FREQ=MONTHLY".'),
            'people' => $schema->array()->items($schema->string())->description('Family members it\'s for, by name.'),
            'location' => $schema->string(),
            'notes' => $schema->string(),
            'kind' => $schema->string()->enum(['event', 'birthday', 'anniversary'])->description('Birthdays and anniversaries repeat yearly on their own.'),
        ];
    }
}
