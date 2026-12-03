<?php

namespace App\Http\Controllers\Api;

use App\Models\Event;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class EventReminderController extends ApiController
{
    public function show(Event $event): JsonResponse
    {
        $member = $this->member();
        $canSet = $event->newQuery()->whereKey($event->id)->visibleTo($member->id)->exists();
        $saved = $this->preference($event)->first();

        return response()->json([
            'can_set' => $canSet,
            'sms' => (bool) $saved?->sms,
            'email' => (bool) $saved?->email,
            'minutes' => $saved?->minutes,
            'sms_enabled' => $member->reminder_sms,
            'email_enabled' => $member->reminder_email && $member->user?->hasVerifiedEmail(),
        ]);
    }

    public function update(Event $event, Request $request): JsonResponse
    {
        $member = $this->member();
        $data = $request->validate([
            'sms' => ['required', 'boolean'],
            'email' => ['required', 'boolean'],
            'minutes' => ['nullable', 'integer', Rule::in(ReminderSettingsController::LEAD_TIMES)],
        ]);

        if (! $data['sms'] && ! $data['email']) {
            $this->preference($event)->delete();

            return $this->show($event);
        }

        abort_unless($event->newQuery()->whereKey($event->id)->visibleTo($member->id)->exists(), 403);
        abort_if(
            ($data['sms'] && ! $member->reminder_sms) ||
            ($data['email'] && (! $member->reminder_email || ! $member->user?->hasVerifiedEmail())),
            422,
            'Enable the reminder channel in Family settings first.',
        );

        DB::table('event_reminder_preferences')->upsert([
            [
                'event_id' => $event->id,
                'membership_id' => $member->id,
                'sms' => $data['sms'],
                'email' => $data['email'],
                'minutes' => $data['minutes'] ?? null,
            ],
        ], ['event_id', 'membership_id'], ['sms', 'email', 'minutes']);

        return $this->show($event);
    }

    private function preference(Event $event): Builder
    {
        return DB::table('event_reminder_preferences')
            ->where('event_id', $event->id)
            ->where('membership_id', $this->member()->id);
    }
}
