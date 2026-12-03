<?php

namespace Tests\Feature;

use App\Services\Calendar\Sync\SafeFetcher;
use Tests\TestCase;

class NamedCalendarTest extends TestCase
{
    private function calendar(string $name): string
    {
        return <<<ICS
            BEGIN:VCALENDAR
            VERSION:2.0
            PRODID:-//Test//Calendar//EN
            X-WR-CALNAME:{$name}
            BEGIN:VEVENT
            UID:past-event
            DTSTART;VALUE=DATE:20250105
            SUMMARY:Past event
            END:VEVENT
            BEGIN:VEVENT
            UID:weekly-event
            DTSTART:20261203T180000Z
            RRULE:FREQ=WEEKLY;COUNT=3
            EXDATE:20261210T180000Z
            SUMMARY:Weekly event
            END:VEVENT
            END:VCALENDAR
            ICS;
    }

    public function test_imported_events_are_editable_and_named_feed_only_shares_its_own_events(): void
    {
        $this->travelTo('2026-12-03 12:00');
        $this->startFamily();

        $import = ['ics' => $this->calendar('School')];
        $id = $this->postJson('/api/named-calendars/import', $import)->assertOk()
            ->assertJsonPath('0.added', 2)->assertJsonPath('0.name', 'School')->json('0.id');
        $this->postJson('/api/named-calendars/import', $import)->assertOk()
            ->assertJsonPath('0.added', 0)->assertJsonPath('0.existing', 2);

        $this->postJson('/api/events', ['title' => 'Family only', 'start_date' => '2026-12-03'])->assertCreated();
        $this->postJson('/api/events', [
            'title' => 'School only', 'start_date' => '2026-12-03', 'named_calendar_id' => $id,
        ])->assertCreated()->assertJsonPath('named_calendar_id', $id);

        $events = $this->getJson("/api/events?start=2026-12-03&end=2026-12-10&named_calendar_id={$id}")
            ->assertOk()->assertJsonCount(2)->assertJsonMissing(['title' => 'Family only'])->json();
        $weekly = collect($events)->firstWhere('title', 'Weekly event');
        $this->assertFalse($weekly['read_only']);
        $this->patchJson('/api/events/'.$weekly['event_id'], ['title' => 'Renamed weekly event'])->assertOk();
        $this->postJson('/api/named-calendars/import', $import)->assertOk()->assertJsonPath('0.added', 0);

        $feed = $this->postJson('/api/calendar-feeds', ['named_calendar_id' => $id, 'include_meals' => true])
            ->assertCreated()->assertJsonPath('name', 'School')->assertJsonPath('include_meals', false);
        $path = parse_url($feed->json('url'), PHP_URL_PATH);
        $this->get($path)->assertOk()->assertSee('SUMMARY:Renamed weekly event', false)
            ->assertSee('SUMMARY:Past event', false)->assertSee('SUMMARY:School only', false)
            ->assertDontSee('Family only');
        $this->deleteJson('/api/calendar-feeds/'.$feed->json('id'))->assertNoContent();
        $this->get($path)->assertNotFound();
    }

    public function test_google_link_with_two_ids_imports_two_calendars(): void
    {
        $this->startFamily();
        $this->mock(SafeFetcher::class, function ($mock) {
            $mock->shouldReceive('get')->once()->with('https://calendar.google.com/calendar/ical/first%40group.calendar.google.com/public/basic.ics')
                ->andReturn($this->calendar('First'));
            $mock->shouldReceive('get')->once()->with('https://calendar.google.com/calendar/ical/second%40group.calendar.google.com/public/basic.ics')
                ->andReturn($this->calendar('Second'));
        });

        $this->postJson('/api/named-calendars/import', [
            'url' => 'https://calendar.google.com/calendar/u/0/r?cid=first@group.calendar.google.com&cid=second@group.calendar.google.com',
        ])->assertOk()->assertJsonCount(2)->assertJsonPath('0.name', 'First')->assertJsonPath('1.name', 'Second');
    }
}
