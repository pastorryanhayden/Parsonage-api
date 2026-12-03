<?php

namespace Tests\Feature;

use App\Models\CalendarSubscription;
use App\Services\Calendar\Sync\HostResolver;
use App\Services\Calendar\Sync\SafeFetcher;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CalendarSubscriptionTest extends TestCase
{
    /** @var array<string, list<string>> */
    private array $dns = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->dns = ['school.example.com' => ['93.184.216.34']];
        $this->app->instance(HostResolver::class, new class($this->dns) implements HostResolver
        {
            public function __construct(public array &$dns) {}

            public function resolve(string $host): array
            {
                return $this->dns[$host] ?? [];
            }
        });

        $this->travelTo('2026-12-02 12:00');
    }

    private function schoolFeed(bool $withScrimmage = true): string
    {
        $scrimmage = $withScrimmage ? <<<'ICS'
BEGIN:VEVENT
UID:scrimmage-1
DTSTART:20261205T150000Z
DTEND:20261205T170000Z
SUMMARY:Scrimmage
END:VEVENT
ICS : '';

        return <<<ICS
BEGIN:VCALENDAR
VERSION:2.0
PRODID:-//School//Sports//EN
BEGIN:VEVENT
UID:practice@school
DTSTART;TZID=America/Chicago:20261201T153000
DTEND;TZID=America/Chicago:20261201T170000
RRULE:FREQ=WEEKLY;BYDAY=TU,TH
EXDATE;TZID=America/Chicago:20261203T153000
SUMMARY:Basketball practice
LOCATION:Main gym
END:VEVENT
BEGIN:VEVENT
UID:practice@school
RECURRENCE-ID;TZID=America/Chicago:20261208T153000
DTSTART;TZID=America/Chicago:20261208T180000
DTEND;TZID=America/Chicago:20261208T193000
SUMMARY:Basketball practice (late)
END:VEVENT
{$scrimmage}
BEGIN:VEVENT
UID:cancelled-1
DTSTART:20261210T150000Z
STATUS:CANCELLED
SUMMARY:Cancelled game
END:VEVENT
BEGIN:VEVENT
UID:break
DTSTART;VALUE=DATE:20261221
DTEND;VALUE=DATE:20270104
SUMMARY:Winter break
END:VEVENT
BEGIN:VEVENT
UID:old-1
DTSTART:20250101T150000Z
SUMMARY:Last year's game
END:VEVENT
END:VCALENDAR
ICS;
    }

    public function test_an_outside_calendar_comes_in_read_only(): void
    {
        $this->startFamily();
        $molly = $this->postJson('/api/members', ['name' => 'Molly', 'role' => 'kid'])->json('id');

        Http::fake(['https://school.example.com/*' => Http::response($this->schoolFeed(), 200, ['Content-Type' => 'text/calendar'])]);

        $created = $this->postJson('/api/calendar-subscriptions', [
            'name' => 'Basketball',
            'url' => 'webcal://school.example.com/cal/team.ics',
            'member_id' => $molly,
        ])->assertCreated();

        $created->assertJsonPath('url', 'https://school.example.com/cal/team.ics')
            ->assertJsonPath('synced.events', 4) // practice, its moved day, scrimmage, winter break
            ->assertJsonPath('event_count', 4)
            ->assertJsonPath('last_error', null);

        $december = collect($this->getJson('/api/events?start=2026-12-01&end=2026-12-12')->assertOk()->json());

        $practices = $december->filter(fn ($e) => str_starts_with($e['title'], 'Basketball practice'))
            ->map(fn ($e) => $e['starts_at'])->values()->all();
        $this->assertSame([
            '2026-12-01T15:30:00-06:00',
            // the 3rd was cancelled; the 8th moved to the evening
            '2026-12-08T18:00:00-06:00',
            '2026-12-10T15:30:00-06:00',
        ], $practices);

        $scrimmage = $december->firstWhere('title', 'Scrimmage');
        $this->assertTrue($scrimmage['read_only']);
        $this->assertSame('Basketball', $scrimmage['calendar']);
        $this->assertSame([$molly], $scrimmage['member_ids']);
        $this->assertNull($december->firstWhere('title', 'Cancelled game'));

        // It belongs to Molly's view.
        $this->assertCount(4, $this->getJson("/api/events?start=2026-12-01&end=2026-12-12&member_id={$molly}")->json());

        $this->patchJson('/api/events/'.$scrimmage['event_id'], ['title' => 'Mine'])->assertStatus(422);
        $this->deleteJson('/api/events/'.$scrimmage['event_id'])->assertStatus(422);
    }

    public function test_a_refresh_drops_what_the_outside_calendar_removed(): void
    {
        $this->startFamily();

        Http::fakeSequence('https://school.example.com/*')
            ->push($this->schoolFeed())
            ->push($this->schoolFeed(withScrimmage: false));

        $id = $this->postJson('/api/calendar-subscriptions', ['name' => 'School', 'url' => 'https://school.example.com/team.ics'])
            ->assertCreated()->json('id');

        $this->postJson("/api/calendar-subscriptions/{$id}/sync")->assertOk()
            ->assertJsonPath('synced.events', 3)
            ->assertJsonPath('synced.removed', 1);

        $this->assertNull(collect($this->getJson('/api/events?start=2026-12-01&end=2026-12-12')->json())->firstWhere('title', 'Scrimmage'));
    }

    public function test_the_hourly_sync_refreshes_every_calendar_and_records_failures(): void
    {
        $this->startFamily();

        Http::fakeSequence('https://school.example.com/*')
            ->push($this->schoolFeed())
            ->push('Not found', 404);

        $id = $this->postJson('/api/calendar-subscriptions', ['name' => 'School', 'url' => 'https://school.example.com/team.ics'])->json('id');

        $this->artisan('parsonage:sync-calendars')->assertSuccessful();

        $subscription = CalendarSubscription::withoutGlobalScopes()->find($id);
        $this->assertStringContainsString('(404)', $subscription->last_error);
        // Events from the last good sync stay put.
        $this->assertSame(4, $subscription->events()->count());
    }

    public function test_links_into_private_networks_are_refused(): void
    {
        $this->startFamily();
        $this->dns['intranet.example.com'] = ['10.0.0.5'];
        $this->dns['sneaky.example.com'] = ['93.184.216.35', '127.0.0.1'];
        $this->dns['redirector.example.com'] = ['93.184.216.36'];

        Http::fake([
            'https://redirector.example.com/*' => Http::response('', 302, ['Location' => 'https://intranet.example.com/cal.ics']),
            '*' => Http::response($this->schoolFeed()),
        ]);

        foreach ([
            'http://school.example.com/cal.ics',
            'https://intranet.example.com/cal.ics',
            'https://sneaky.example.com/cal.ics',
            'https://169.254.169.254/latest/meta-data',
            'https://[::1]/cal.ics',
            'https://user:pass@school.example.com/cal.ics',
            'https://nowhere.example.com/cal.ics',
            'https://redirector.example.com/cal.ics',
        ] as $url) {
            $this->postJson('/api/calendar-subscriptions', ['name' => 'Bad', 'url' => $url])
                ->assertUnprocessable()
                ->assertJsonValidationErrors('url');
        }

        $this->getJson('/api/calendar-subscriptions')->assertJsonCount(0);
        Http::assertSentCount(1); // only the redirector was ever contacted
    }

    public function test_something_that_isnt_a_calendar_is_refused(): void
    {
        $this->startFamily();
        Http::fake(['*' => Http::response('<html>Sign in</html>')]);

        $this->postJson('/api/calendar-subscriptions', ['name' => 'Oops', 'url' => 'https://school.example.com/page'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.url.0', "That link didn't return a calendar.");
    }

    public function test_public_address_check(): void
    {
        $this->assertTrue(SafeFetcher::isPublic('93.184.216.34'));
        $this->assertTrue(SafeFetcher::isPublic('2606:2800:220:1:248:1893:25c8:1946'));

        foreach (['127.0.0.1', '10.1.2.3', '172.16.0.1', '192.168.1.1', '169.254.169.254', '100.64.0.1', '0.0.0.0', '::1', 'fc00::1', 'fe80::1', '::ffff:10.0.0.1'] as $ip) {
            $this->assertFalse(SafeFetcher::isPublic($ip), $ip);
        }
    }

    public function test_deleting_a_calendar_removes_its_events(): void
    {
        $this->startFamily();
        Http::fake(['*' => Http::response($this->schoolFeed())]);

        $id = $this->postJson('/api/calendar-subscriptions', ['name' => 'School', 'url' => 'https://school.example.com/team.ics'])->json('id');
        $this->patchJson("/api/calendar-subscriptions/{$id}", ['name' => 'Molly basketball', 'color' => '#ff8800'])
            ->assertOk()->assertJsonPath('color', '#ff8800');

        $this->deleteJson("/api/calendar-subscriptions/{$id}")->assertNoContent();
        $this->getJson('/api/events?start=2026-12-01&end=2026-12-31')->assertJsonCount(0);
    }
}
