<?php

namespace App\Console\Commands;

use App\Models\Household;
use App\Models\Membership;
use App\Services\Calendar\Occurrences;
use App\Services\Reminders\Telnyx;
use Carbon\CarbonImmutable;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;

#[Signature('parsonage:send-calendar-reminders')]
#[Description('Send due calendar reminders to members who opted in')]
class SendCalendarReminders extends Command
{
    public function handle(Telnyx $telnyx, Occurrences $occurrences): int
    {
        $now = CarbonImmutable::now('UTC');
        DB::table('calendar_reminder_deliveries')->where('created_at', '<', $now->subDays(7))->delete();

        $households = Household::query()->whereKey($telnyx->householdIds())->get();
        $failed = false;
        foreach ($households as $household) {
            $zone = $household->timezone ?: 'America/Chicago';
            $local = $now->setTimezone($zone);
            $members = $household->memberships()->whereNotNull('user_id')
                ->where(fn ($query) => $query->where('reminder_sms', true)->orWhere('reminder_email', true))
                ->with('user')->get()->keyBy('id');
            if ($members->isEmpty()) {
                continue;
            }

            $preferences = DB::table('event_reminder_preferences')
                ->whereIn('membership_id', $members->keys())
                ->get()->groupBy('event_id');
            if ($preferences->isEmpty()) {
                continue;
            }

            $events = $occurrences->between($local, $local->addDays(2), $zone, householdId: $household->id);
            foreach ($events as $event) {
                $start = $event['all_day']
                    ? CarbonImmutable::parse($event['date'].' 09:00', $zone)
                    : CarbonImmutable::parse($event['starts_at']);
                if ($start->lte($now)) {
                    continue;
                }

                foreach ($preferences->get($event['event_id'], []) as $preference) {
                    $member = $members[$preference->membership_id];
                    if ($event['member_ids'] && ! in_array($member->id, $event['member_ids'], true)) {
                        continue;
                    }
                    $due = $start->subMinutes($preference->minutes ?? $member->reminder_minutes);
                    if ($due->gt($now) || $due->lt($now->subMinutes(10))) {
                        continue;
                    }

                    $failed = $this->send($telnyx, $member, $event, $preference, $start, $zone, $now) || $failed;
                }
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    private function send(Telnyx $telnyx, Membership $member, array $event, object $preference, CarbonImmutable $start, string $zone, CarbonImmutable $now): bool
    {
        $when = $event['all_day']
            ? $start->format('D, M j').' (all day)'
            : $start->setTimezone($zone)->format('D, M j \a\t g:i A T');
        $message = 'Parsonage reminder: '.$event['title'].' — '.$when;
        $destinations = [
            'sms' => $preference->sms && $member->reminder_sms ? $member->reminder_phone : null,
            'email' => $preference->email && $member->reminder_email && $member->user?->hasVerifiedEmail() ? $member->user->email : null,
        ];

        $failed = false;
        foreach ($destinations as $channel => $to) {
            if (! $to || ! $telnyx->available($channel, $member->household_id)) {
                continue;
            }

            $key = hash('sha256', implode(':', [$member->id, $event['event_id'], $start->timestamp, $channel]));
            if (DB::table('calendar_reminder_deliveries')->where('key', $key)->exists()) {
                continue;
            }

            try {
                $response = $telnyx->send($channel, $to, $message, $key);
            } catch (ConnectionException) {
                $this->warn("Telnyx {$channel} reminder request timed out.");
                $failed = true;

                continue;
            }

            $status = $response->status();
            if (! $response->successful()) {
                $this->warn("Telnyx {$channel} reminder request returned HTTP {$status}.");
                $failed = true;
                if ($status >= 500 || in_array($status, [408, 409, 429], true)) {
                    continue;
                }
            }

            DB::table('calendar_reminder_deliveries')->insertOrIgnore([
                'key' => $key,
                'membership_id' => $member->id,
                'created_at' => $now,
            ]);
        }

        return $failed;
    }
}
