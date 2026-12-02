<?php

namespace App\Console\Commands;

use App\Models\CalendarSubscription;
use App\Services\Calendar\Sync\CalendarSync;
use App\Services\Calendar\Sync\CalendarSyncFailed;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Runs inline rather than through a queue, so the only server setup it needs
 * is Forge's scheduler. Each link is fetched with a 20 second timeout.
 */
#[Signature('parsonage:sync-calendars')]
#[Description('Refresh every outside calendar a family subscribes to')]
class SyncCalendars extends Command
{
    public function handle(CalendarSync $sync): int
    {
        CalendarSubscription::withoutGlobalScopes()->orderBy('id')->each(function (CalendarSubscription $subscription) use ($sync) {
            try {
                $result = $sync->sync($subscription);
                $this->line("{$subscription->name}: {$result['events']} events");
            } catch (CalendarSyncFailed $e) {
                $this->warn("{$subscription->name}: {$e->getMessage()}");
            }
        });

        return self::SUCCESS;
    }
}
