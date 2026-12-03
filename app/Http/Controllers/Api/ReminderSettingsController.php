<?php

namespace App\Http\Controllers\Api;

use App\Services\Reminders\Telnyx;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ReminderSettingsController extends ApiController
{
    public const LEAD_TIMES = [5, 15, 30, 60, 120, 1440];

    public function show(Telnyx $telnyx): JsonResponse
    {
        $member = $this->member();

        return response()->json([
            'household_id' => $member->household_id,
            'sms' => $member->reminder_sms,
            'email' => $member->reminder_email,
            'phone' => $member->reminder_phone,
            'minutes' => $member->reminder_minutes,
            'sms_available' => $telnyx->available('sms', $member->household_id),
            'email_available' => $telnyx->available('email', $member->household_id),
        ]);
    }

    public function update(Request $request, Telnyx $telnyx): JsonResponse
    {
        $data = $request->validate([
            'sms' => ['required', 'boolean'],
            'email' => ['required', 'boolean'],
            'phone' => ['required_if:sms,true', 'nullable', 'regex:/^\+[1-9][0-9]{7,14}$/D'],
            'minutes' => ['required', 'integer', Rule::in(self::LEAD_TIMES)],
        ]);

        if ($data['email'] && ! $request->user()->hasVerifiedEmail()) {
            throw ValidationException::withMessages(['email' => 'Confirm your account email before enabling email reminders.']);
        }

        $member = $this->member();
        $phone = $data['sms'] ? $data['phone'] : null;
        $optedInAt = $member->reminder_sms && $phone === $member->reminder_phone
            ? $member->reminder_sms_opted_in_at
            : now();

        $member->forceFill([
            'reminder_sms' => $data['sms'],
            'reminder_email' => $data['email'],
            'reminder_phone' => $phone,
            'reminder_sms_opted_in_at' => $data['sms'] ? $optedInAt : null,
            'reminder_minutes' => $data['minutes'],
        ])->save();

        return $this->show($telnyx);
    }
}
