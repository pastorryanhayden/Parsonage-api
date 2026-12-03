<?php

namespace Tests\Feature;

use App\Models\Household;
use App\Support\CurrentHousehold;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CalendarReminderTest extends TestCase
{
    private function configure(Household $household): void
    {
        config([
            'services.telnyx.household_ids' => [$household->id],
            'services.telnyx.key' => 'test-key',
            'services.telnyx.sms_from' => '+12175550100',
            'services.telnyx.email_from' => 'reminders@example.org',
        ]);
    }

    public function test_settings_are_opt_in_and_email_must_be_verified(): void
    {
        [$user, $household, $member] = $this->startFamily();
        $this->configure($household);
        $user->forceFill(['email_verified_at' => null])->save();

        $this->getJson('/api/reminder-settings')->assertOk()
            ->assertJsonPath('sms', false)->assertJsonPath('email', false)
            ->assertJsonPath('email_available', true)->assertJsonPath('sms_available', true);
        $this->putJson('/api/reminder-settings', ['sms' => true, 'email' => false, 'minutes' => 30])
            ->assertUnprocessable()->assertJsonValidationErrors('phone');
        $this->putJson('/api/reminder-settings', ['sms' => false, 'email' => true, 'minutes' => 30])
            ->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->putJson('/api/reminder-settings', ['sms' => true, 'email' => false, 'phone' => '+12175550101', 'minutes' => 15])
            ->assertOk()->assertJsonPath('phone', '+12175550101')->assertJsonPath('minutes', 15);

        $this->assertNotSame('+12175550101', $member->fresh()->getRawOriginal('reminder_phone'));
        $this->assertArrayNotHasKey('reminder_phone', $member->fresh()->toArray());
    }

    public function test_only_due_visible_occurrences_are_sent_and_transient_failures_reuse_the_same_key(): void
    {
        $this->travelTo('2026-12-03 14:30:00 UTC');
        [$user, $household, $member] = $this->startFamily();
        $this->configure($household);
        $this->putJson('/api/reminder-settings', [
            'sms' => true, 'email' => true, 'phone' => '+12175550101', 'minutes' => 30,
        ])->assertOk();

        $kid = $this->postJson('/api/members', ['name' => 'Kid', 'role' => 'kid'])->assertCreated()->json('id');
        $private = $this->postJson('/api/events', ['title' => 'Someone else', 'starts_at' => '2026-12-03 09:00', 'member_ids' => [$kid]])->assertCreated()->json('id');
        $this->putJson("/api/events/{$private}/my-reminder", ['sms' => true, 'email' => false])->assertForbidden();
        $this->postJson('/api/events', ['title' => 'No reminder chosen', 'starts_at' => '2026-12-03 09:00'])->assertCreated();
        $emailOnly = $this->postJson('/api/events', ['title' => 'Email only', 'starts_at' => '2026-12-03 10:00'])->assertCreated()->json('id');
        $this->putJson("/api/events/{$emailOnly}/my-reminder", ['sms' => false, 'email' => true, 'minutes' => 60])->assertOk();
        $tomorrow = $this->postJson('/api/events', ['title' => 'Tomorrow', 'starts_at' => '2026-12-04 09:00'])->assertCreated()->json('id');
        $weekly = $this->postJson('/api/events', ['title' => 'Weekly', 'starts_at' => '2026-11-26 09:00', 'rrule' => 'FREQ=WEEKLY'])->assertCreated()->json('id');
        $break = $this->postJson('/api/events', ['title' => 'All-day break', 'start_date' => '2026-12-03', 'end_date' => '2026-12-05'])
            ->assertCreated()->json('id');

        foreach ([$break, $weekly, $tomorrow] as $id) {
            $this->putJson("/api/events/{$id}/my-reminder", ['sms' => true, 'email' => true])->assertOk();
        }

        // Another household's matching event is excluded even if that member opts in.
        [, , $otherMember] = $this->startFamily('Other', 'Other family');
        $otherMember->forceFill(['reminder_email' => true])->save();
        $this->postJson('/api/events', ['title' => 'Other family event', 'starts_at' => '2026-12-03 09:00'])->assertCreated();
        app(CurrentHousehold::class)->clear();

        Http::preventStrayRequests();
        Http::fake([
            'https://api.telnyx.com/v2/messages' => Http::sequence()->push([], 503)->push([], 200)->push([], 200)->push([], 200),
            'https://api.telnyx.com/v2/email_messages' => Http::response([], 202),
        ]);
        $this->artisan('parsonage:send-calendar-reminders')->assertFailed();
        $this->artisan('parsonage:send-calendar-reminders')->assertSuccessful();
        $this->artisan('parsonage:send-calendar-reminders')->assertSuccessful();

        Http::assertSentCount(5);
        Http::assertNotSent(fn (Request $request) => str_contains($request['text'] ?? $request['text_body'] ?? '', 'No reminder chosen'));
        Http::assertSent(fn (Request $request) => $request->url() === 'https://api.telnyx.com/v2/messages'
            && $request['use_profile_webhooks'] === false);
        Http::assertSent(fn (Request $request) => $request->url() === 'https://api.telnyx.com/v2/email_messages'
            && $request['to'] === [$user->email] && str_contains($request['text_body'], 'All-day break')
            && $request->hasHeader('Authorization', 'Bearer test-key'));
        $retriedSms = Http::recorded(fn (Request $request) => str_contains($request['text'] ?? '', 'All-day break'))->values();
        $this->assertCount(2, $retriedSms);
        $this->assertSame($retriedSms[0][0]->header('Idempotency-Key'), $retriedSms[1][0]->header('Idempotency-Key'));
        $this->assertSame(4, DB::table('calendar_reminder_deliveries')->where('membership_id', $member->id)->count());

        $this->travelTo('2026-12-03 15:00:00 UTC');
        $this->artisan('parsonage:send-calendar-reminders')->assertSuccessful();
        Http::assertSent(fn (Request $request) => str_contains($request['text_body'] ?? '', 'Email only'));
        Http::assertNotSent(fn (Request $request) => str_contains($request['text'] ?? '', 'Email only'));

        $this->travelTo('2026-12-04 14:30:00 UTC');
        $this->artisan('parsonage:send-calendar-reminders')->assertSuccessful();
        Http::assertNotSent(fn (Request $request) => $request->hasHeader('Idempotency-Key', hash('sha256', implode(':', [
            $member->id, $break, strtotime('2026-12-04 15:00 UTC'), 'email',
        ]))));
    }
}
