<?php

namespace App\Services\Reminders;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class Telnyx
{
    public function householdIds(): array
    {
        return config('services.telnyx.household_ids');
    }

    public function available(string $channel, int $householdId): bool
    {
        return in_array($householdId, $this->householdIds(), true)
            && filled(config('services.telnyx.key'))
            && filled(config("services.telnyx.{$channel}_from"));
    }

    public function send(string $channel, string $to, string $text, string $key): Response
    {
        $from = config("services.telnyx.{$channel}_from");
        $sms = $channel === 'sms';

        return Http::withToken(config('services.telnyx.key'))
            ->withHeaders(['Idempotency-Key' => $key])
            ->acceptJson()
            ->connectTimeout(3)
            ->timeout(8)
            ->post('https://api.telnyx.com/v2/'.($sms ? 'messages' : 'email_messages'), $sms ? [
                'from' => $from,
                'to' => $to,
                'text' => Str::limit($text, 155),
                'type' => 'SMS',
                'use_profile_webhooks' => false,
            ] : [
                'from' => $from,
                'to' => [$to],
                'subject' => 'Calendar reminder from Parsonage',
                'text_body' => $text,
            ]);
    }
}
