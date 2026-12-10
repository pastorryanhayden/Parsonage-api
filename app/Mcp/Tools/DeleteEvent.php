<?php

namespace App\Mcp\Tools;

use App\Models\Event;
use App\Services\Calendar\EventRemover;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\ValidationException;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[IsDestructive]
#[Description('Take an event off the family calendar, by the event_id that get-week or add-event gave. For a repeating event, say which: scope "one" skips just the date given, "following" ends the series before that date, and "all" deletes every one. Events from an outside calendar can\'t be deleted here.')]
class DeleteEvent extends FamilyTool
{
    public function handle(Request $request, EventRemover $remover): Response
    {
        $data = $request->validate([
            'event_id' => ['required', 'integer'],
            'scope' => ['nullable', 'in:one,following,all'],
            'date' => ['nullable', 'date_format:Y-m-d', 'required_if:scope,one,following'],
        ]);

        $event = Event::query()->with('subscription')->find($data['event_id']);

        if (! $event) {
            throw ValidationException::withMessages(['event_id' => 'There\'s no event with that id on the family calendar. Look it up with get-week.']);
        }

        if ($event->isReadOnly()) {
            $name = $event->subscription?->name ?? 'another calendar';
            throw ValidationException::withMessages(['event_id' => "\"{$event->title}\" comes from {$name}, so it has to be changed there."]);
        }

        $scope = $data['scope'] ?? null;

        if ($event->rrule && $scope === null) {
            throw ValidationException::withMessages(['scope' => "\"{$event->title}\" repeats. Say whether to skip one date (scope \"one\" with a date), end the series from a date (\"following\"), or delete every one (\"all\")."]);
        }

        $title = $event->title;
        $date = $scope === 'all' || $scope === null ? null : $data['date'];
        $result = $remover->remove($event, $date, $scope === 'following', $this->tz());

        return Response::json(match ($result) {
            'skipped' => ['skipped' => $title, 'date' => $date],
            'ended' => ['ended_series' => $title, 'last_day_before' => $date],
            default => ['deleted' => $title],
        });
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'event_id' => $schema->integer()->description('The event_id from get-week.')->required(),
            'scope' => $schema->string()->enum(['one', 'following', 'all'])->description('Needed for a repeating event: one date, that date and later, or all of them.'),
            'date' => $schema->string()->description('YYYY-MM-DD the repeat falls on, for scope "one" or "following".'),
        ];
    }
}
