<?php

namespace Tests\Feature;

use App\Models\Membership;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CalendarTest extends TestCase
{
    private function kid(string $name = 'Molly'): int
    {
        return $this->postJson('/api/members', ['name' => $name, 'role' => 'kid'])->assertCreated()->json('id');
    }

    public function test_times_are_read_and_shown_in_the_familys_time_zone(): void
    {
        $this->startFamily();

        $event = $this->postJson('/api/events', [
            'title' => 'Molly game',
            'starts_at' => '2026-12-04 18:00',
            'ends_at' => '2026-12-04 19:30',
            'location' => 'Lincoln Gym',
        ])->assertCreated();

        $event->assertJsonPath('starts_at', '2026-12-04T18:00:00-06:00')
            ->assertJsonPath('ends_at', '2026-12-04T19:30:00-06:00')
            ->assertJsonPath('all_day', false);

        $this->getJson('/api/events?start=2026-12-04&end=2026-12-04')
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.title', 'Molly game')
            ->assertJsonPath('0.date', '2026-12-04');

        // 11 PM on the 4th at home is already the 5th in UTC; it still belongs to the 4th.
        $this->postJson('/api/events', ['title' => 'Late call', 'starts_at' => '2026-12-04 23:00'])->assertCreated();
        $this->getJson('/api/events?start=2026-12-05&end=2026-12-05')->assertJsonCount(0);
        $this->getJson('/api/events?start=2026-12-04&end=2026-12-04')->assertJsonCount(2);
    }

    public function test_a_weekly_repeat_keeps_its_local_time_across_daylight_saving(): void
    {
        $this->startFamily();

        $this->postJson('/api/events', [
            'title' => 'Church',
            'starts_at' => '2026-10-25 10:30',
            'ends_at' => '2026-10-25 12:00',
            'rrule' => 'RRULE:freq=weekly',
        ])->assertCreated()->assertJsonPath('rrule', 'FREQ=WEEKLY');

        $sundays = $this->getJson('/api/events?start=2026-10-20&end=2026-11-15')->assertOk()->assertJsonCount(4);

        $this->assertSame(
            ['2026-10-25T10:30:00-05:00', '2026-11-01T10:30:00-06:00', '2026-11-08T10:30:00-06:00', '2026-11-15T10:30:00-06:00'],
            array_column($sundays->json(), 'starts_at'),
        );
    }

    public function test_one_day_or_the_rest_of_a_series_can_be_removed(): void
    {
        $this->startFamily();

        $id = $this->postJson('/api/events', [
            'title' => 'Piano',
            'starts_at' => '2026-12-01 16:00',
            'rrule' => 'FREQ=WEEKLY;BYDAY=TU',
        ])->assertCreated()->json('id');

        $this->deleteJson("/api/events/{$id}?date=2026-12-08")->assertNoContent();
        $this->assertSame(
            ['2026-12-01', '2026-12-15', '2026-12-22', '2026-12-29'],
            array_column($this->getJson('/api/events?start=2026-12-01&end=2026-12-31')->json(), 'date'),
        );

        $this->deleteJson("/api/events/{$id}?date=2026-12-22&following=1")->assertNoContent();
        $this->assertSame(
            ['2026-12-01', '2026-12-15'],
            array_column($this->getJson('/api/events?start=2026-12-01&end=2026-12-31')->json(), 'date'),
        );

        $this->getJson("/api/events/{$id}")->assertJsonPath('skipped_dates', ['2026-12-08']);

        $this->deleteJson("/api/events/{$id}")->assertNoContent();
        $this->getJson('/api/events?start=2026-12-01&end=2026-12-31')->assertJsonCount(0);
    }

    public function test_deleting_an_event_takes_its_reminder_choices_with_it(): void
    {
        [, , $ryan] = $this->startFamily();

        $id = $this->postJson('/api/events', ['title' => 'Dentist', 'starts_at' => '2026-12-08 09:00'])->assertCreated()->json('id');
        DB::table('event_reminder_preferences')->insert(['event_id' => $id, 'membership_id' => $ryan->id, 'sms' => false, 'email' => true, 'minutes' => 60]);

        $this->deleteJson("/api/events/{$id}")->assertNoContent();

        $this->getJson("/api/events/{$id}")->assertNotFound();
        $this->assertDatabaseMissing('event_reminder_preferences', ['event_id' => $id]);
    }

    public function test_birthdays_repeat_yearly_as_all_day_events(): void
    {
        $this->startFamily();

        $this->postJson('/api/events', ['title' => 'Amanda\'s birthday', 'kind' => 'birthday', 'start_date' => '1990-03-14'])
            ->assertCreated()
            ->assertJsonPath('all_day', true)
            ->assertJsonPath('start_date', '1990-03-14')
            ->assertJsonPath('rrule', 'FREQ=YEARLY');

        $this->getJson('/api/events?start=2027-03-01&end=2027-03-31')
            ->assertJsonCount(1)
            ->assertJsonPath('0.date', '2027-03-14')
            ->assertJsonPath('0.end_date', '2027-03-14')
            ->assertJsonPath('0.starts_at', null);
    }

    public function test_bad_input_is_explained(): void
    {
        $this->startFamily();

        $this->postJson('/api/events', ['title' => 'Oops', 'starts_at' => '2026-12-04 18:00', 'rrule' => 'FREQ=SECONDLY'])
            ->assertUnprocessable()->assertJsonValidationErrors('rrule');
        $this->postJson('/api/events', ['title' => 'Oops'])
            ->assertUnprocessable()->assertJsonValidationErrors('starts_at');
        $this->postJson('/api/events', ['title' => 'Oops', 'starts_at' => '2026-12-04 18:00', 'ends_at' => '2026-12-04 17:00'])
            ->assertUnprocessable()->assertJsonValidationErrors('ends_at');
        $this->getJson('/api/events?start=2026-01-01&end=2026-12-31')
            ->assertUnprocessable()->assertJsonValidationErrors('end');
    }

    public function test_the_week_shows_events_and_dinners_and_filters_by_person(): void
    {
        $this->startFamily();
        $molly = $this->kid('Molly');
        $sam = $this->kid('Sam');

        $this->postJson('/api/events', ['title' => 'Grandma visiting', 'start_date' => '2026-12-06', 'end_date' => '2026-12-08'])->assertCreated();
        $this->postJson('/api/events', ['title' => 'Molly game', 'starts_at' => '2026-12-07 18:00', 'member_ids' => [$molly]])
            ->assertCreated()->assertJsonPath('member_ids', [$molly]);
        $this->postJson('/api/events', ['title' => 'Sam dentist', 'starts_at' => '2026-12-07 09:00', 'member_ids' => [$sam]])->assertCreated();
        $this->putJson('/api/meal-plan/2026-12-07', ['text' => 'Tacos'])->assertCreated();

        $week = $this->getJson('/api/week?start=2026-12-06')->assertOk();

        $week->assertJsonCount(7, 'days')
            ->assertJsonPath('timezone', 'America/Chicago')
            ->assertJsonCount(1, 'days.0.events')
            ->assertJsonPath('days.1.events.0.title', 'Grandma visiting') // all-day first
            ->assertJsonPath('days.1.events.1.title', 'Sam dentist')
            ->assertJsonPath('days.1.events.2.title', 'Molly game')
            ->assertJsonPath('days.1.meals.0.text', 'Tacos')
            ->assertJsonCount(1, 'days.2.events')
            ->assertJsonCount(0, 'days.3.events');

        $colors = $week->json('days.1.events.2.colors');
        $this->assertCount(1, $colors);

        $this->getJson("/api/week?start=2026-12-06&member_id={$molly}")
            ->assertJsonCount(2, 'days.1.events')
            ->assertJsonPath('days.1.events.1.title', 'Molly game');
    }

    public function test_another_familys_event_is_not_found(): void
    {
        $this->startFamily();
        $id = $this->postJson('/api/events', ['title' => 'Ours', 'starts_at' => '2026-12-04 18:00'])->json('id');

        $this->startFamily('Someone', 'The Others');

        $this->getJson("/api/events/{$id}")->assertNotFound();
        $this->patchJson("/api/events/{$id}", ['title' => 'Mine now'])->assertNotFound();
    }

    public function test_an_event_can_be_moved_and_reassigned(): void
    {
        $this->startFamily();
        $molly = $this->kid();
        $id = $this->postJson('/api/events', ['title' => 'Practice', 'starts_at' => '2026-12-04 18:00'])->json('id');

        $this->patchJson("/api/events/{$id}", ['starts_at' => '2026-12-05 09:00', 'member_ids' => [$molly]])
            ->assertOk()
            ->assertJsonPath('starts_at', '2026-12-05T09:00:00-06:00')
            ->assertJsonPath('member_ids', [$molly]);

        $this->patchJson("/api/events/{$id}", ['all_day' => true, 'start_date' => '2026-12-05'])
            ->assertOk()
            ->assertJsonPath('all_day', true)
            ->assertJsonPath('starts_at', null)
            ->assertJsonPath('start_date', '2026-12-05');
    }

    public function test_the_family_time_zone_can_change(): void
    {
        $this->startFamily();

        $this->patchJson('/api/household', ['timezone' => 'America/New_York'])->assertOk()->assertJsonPath('timezone', 'America/New_York');
        $this->patchJson('/api/household', ['timezone' => 'Mars/Olympus'])->assertUnprocessable();

        $this->postJson('/api/events', ['title' => 'Call', 'starts_at' => '2026-12-04 18:00'])
            ->assertJsonPath('starts_at', '2026-12-04T18:00:00-05:00');
    }

    public function test_a_teen_cannot_add_a_feed_for_the_whole_family_but_can_for_themselves(): void
    {
        [, $household] = $this->startFamily();

        $teen = User::factory()->create();
        $membership = Membership::create(['household_id' => $household->id, 'user_id' => $teen->id, 'name' => 'Ava', 'role' => 'teen']);
        Sanctum::actingAs($teen);

        $this->postJson('/api/calendar-feeds')->assertForbidden();
        $this->postJson('/api/calendar-feeds', ['member_id' => $membership->id])->assertCreated();
        $this->postJson('/api/events', ['title' => 'Youth group', 'starts_at' => '2026-12-06 18:00'])->assertCreated();
    }
    public function test_calendar_titles_drop_a_leading_family_name_and_keep_it_in_who(): void
    {
        $this->startFamily();
        $noah = $this->kid('Noah');
        $darci = $this->kid('Darci');
        $addie = $this->kid('Addie');
        $noahColor = Membership::find($noah)->color;

        $this->postJson('/api/events', ['title' => 'Noah: Renflexus', 'starts_at' => '2026-12-16 09:30', 'member_ids' => [$noah]])->assertCreated();
        $this->postJson('/api/events', ['title' => 'Darci/Addie: 1/2 Day', 'starts_at' => '2026-12-18 11:45'])->assertCreated();
        $this->postJson('/api/events', ['title' => 'Addie - Sarah Bush Lincoln', 'starts_at' => '2026-12-16 15:00'])->assertCreated();
        $this->postJson('/api/events', ['title' => 'BBC: Cantata', 'starts_at' => '2026-12-19 18:00'])->assertCreated();
        $this->postJson('/api/events', ['title' => 'Piano', 'starts_at' => '2026-12-17 16:00', 'member_ids' => [$darci]])->assertCreated();

        $events = collect($this->getJson('/api/events?start=2026-12-15&end=2026-12-21')->assertOk()->json())->keyBy('title');

        // The stored title stays as typed; only the label changes.
        $this->assertSame('Renflexus', $events['Noah: Renflexus']['display_title']);
        $this->assertSame('Noah', $events['Noah: Renflexus']['who']);
        $this->assertSame([$noahColor], $events['Noah: Renflexus']['colors']);

        // Names with no one assigned still give the event their colors.
        $this->assertSame('1/2 Day', $events['Darci/Addie: 1/2 Day']['display_title']);
        $this->assertSame('Darci and Addie', $events['Darci/Addie: 1/2 Day']['who']);
        $this->assertSame([Membership::find($darci)->color, Membership::find($addie)->color], $events['Darci/Addie: 1/2 Day']['colors']);
        $this->assertSame([], $events['Darci/Addie: 1/2 Day']['member_ids']);

        $this->assertSame('Sarah Bush Lincoln', $events['Addie - Sarah Bush Lincoln']['display_title']);

        // A prefix that isn't a family member is part of the title.
        $this->assertSame('BBC: Cantata', $events['BBC: Cantata']['display_title']);
        $this->assertNull($events['BBC: Cantata']['who']);

        $this->assertSame('Piano', $events['Piano']['display_title']);
        $this->assertSame('Darci', $events['Piano']['who']);
    }
}
