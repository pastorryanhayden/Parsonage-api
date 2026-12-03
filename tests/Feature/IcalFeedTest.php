<?php

namespace Tests\Feature;

use Sabre\VObject\Reader;
use Tests\TestCase;

class IcalFeedTest extends TestCase
{
    private function feedPath(string $url): string
    {
        return parse_url($url, PHP_URL_PATH);
    }

    public function test_the_family_feed_has_events_repeats_and_dinners(): void
    {
        $this->travelTo('2026-12-02 12:00');
        $this->startFamily();
        $molly = $this->postJson('/api/members', ['name' => 'Molly', 'role' => 'kid'])->json('id');

        $piano = $this->postJson('/api/events', [
            'title' => 'Piano', 'starts_at' => '2026-12-01 16:00', 'rrule' => 'FREQ=WEEKLY', 'member_ids' => [$molly],
        ])->json('id');
        $this->deleteJson("/api/events/{$piano}?date=2026-12-08")->assertNoContent();
        $this->postJson('/api/events', ['title' => 'Christmas break', 'start_date' => '2026-12-21', 'end_date' => '2027-01-02'])->assertCreated();
        $this->putJson('/api/meal-plan/2026-12-03', ['text' => 'Chili'])->assertCreated();
        $this->putJson('/api/meal-plan/2026-12-04', ['kind' => 'out', 'text' => 'Christmas party'])->assertCreated();
        $this->putJson('/api/meal-plan/2026-12-05', ['meal' => 'lunch', 'text' => 'Sandwiches'])->assertCreated();

        $feed = $this->postJson('/api/calendar-feeds')->assertCreated()
            ->assertJsonPath('name', 'Whole family')
            ->assertJsonPath('include_meals', true);
        $this->assertStringStartsWith('webcal://', $feed->json('webcal_url'));

        // No sign-in: the link is the key.
        $this->app['auth']->forgetGuards();
        $response = $this->get($this->feedPath($feed->json('url')))->assertOk();
        $this->assertStringStartsWith('text/calendar', $response->headers->get('Content-Type'));

        $calendar = Reader::read($response->getContent());
        $this->assertSame('The Haydens', (string) $calendar->{'X-WR-CALNAME'});
        $this->assertSame('America/Chicago', (string) $calendar->VTIMEZONE->TZID);

        $events = collect($calendar->select('VEVENT'))->keyBy(fn ($e) => (string) $e->SUMMARY);

        $this->assertTrue($events->has('Piano (Molly)'));
        $this->assertSame('FREQ=WEEKLY', (string) $events['Piano (Molly)']->RRULE);
        $this->assertSame('America/Chicago', (string) $events['Piano (Molly)']->DTSTART['TZID']);
        $this->assertSame('20261201T160000', $events['Piano (Molly)']->DTSTART->getValue());
        $this->assertSame('20261208T160000', $events['Piano (Molly)']->EXDATE->getValue());

        $this->assertSame('20261221', $events['Christmas break']->DTSTART->getValue());
        $this->assertSame('20270103', $events['Christmas break']->DTEND->getValue());

        $this->assertSame('TRANSPARENT', (string) $events['Dinner: Chili']->TRANSP);
        $this->assertTrue($events->has('Dinner out: Christmas party'));
        $this->assertTrue($events->has('Lunch: Sandwiches'));

        // Calendar apps expanding the feed land on the same local times.
        $expanded = $calendar->expand(new \DateTime('2026-12-01'), new \DateTime('2026-12-31'));
        $pianoDays = collect($expanded->select('VEVENT'))
            ->filter(fn ($e) => (string) $e->SUMMARY === 'Piano (Molly)')
            ->map(fn ($e) => $e->DTSTART->getDateTime()->setTimezone(new \DateTimeZone('America/Chicago'))->format('m-d H:i'))
            ->values()->all();
        $this->assertSame(['12-01 16:00', '12-15 16:00', '12-22 16:00', '12-29 16:00'], $pianoDays);
    }

    public function test_a_persons_feed_has_their_events_and_family_ones_only(): void
    {
        $this->travelTo('2026-12-02 12:00');
        $this->startFamily();
        $molly = $this->postJson('/api/members', ['name' => 'Molly', 'role' => 'kid'])->json('id');
        $sam = $this->postJson('/api/members', ['name' => 'Sam', 'role' => 'kid'])->json('id');

        $this->postJson('/api/events', ['title' => 'Molly game', 'starts_at' => '2026-12-07 18:00', 'member_ids' => [$molly]]);
        $this->postJson('/api/events', ['title' => 'Sam dentist', 'starts_at' => '2026-12-07 09:00', 'member_ids' => [$sam]]);
        $this->postJson('/api/events', ['title' => 'Family photos', 'starts_at' => '2026-12-12 14:00']);

        $url = $this->postJson('/api/calendar-feeds', ['member_id' => $molly, 'include_meals' => false])
            ->assertCreated()->assertJsonPath('name', 'Molly')->json('url');

        $ics = $this->get($this->feedPath($url))->assertOk()->getContent();

        $this->assertStringContainsString('SUMMARY:Molly game', $ics);
        $this->assertStringContainsString('SUMMARY:Family photos', $ics);
        $this->assertStringNotContainsString('Sam dentist', $ics);
        $this->assertStringContainsString('X-WR-CALNAME:Molly · The Haydens', $ics);
    }

    public function test_a_revoked_or_made_up_link_shows_nothing(): void
    {
        $this->startFamily();
        $feed = $this->postJson('/api/calendar-feeds')->assertCreated();

        $this->getJson('/api/calendar-feeds')->assertJsonCount(1);
        $this->deleteJson('/api/calendar-feeds/'.$feed->json('id'))->assertNoContent();
        $this->getJson('/api/calendar-feeds')->assertJsonCount(0);

        $this->get($this->feedPath($feed->json('url')))->assertNotFound();
        $this->get('/api/ical/'.str_repeat('a', 48).'.ics')->assertNotFound();
    }
}
