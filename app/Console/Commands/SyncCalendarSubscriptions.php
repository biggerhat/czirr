<?php

namespace App\Console\Commands;

use App\Models\CalendarSubscription;
use App\Services\CalendarSubscriptionSync;
use Illuminate\Console\Command;

class SyncCalendarSubscriptions extends Command
{
    protected $signature = 'calendars:sync {--force : Sync every feed, not only the ones due}';

    protected $description = 'Refresh subscribed outside calendars';

    public function handle(CalendarSubscriptionSync $sync): int
    {
        $due = CalendarSubscription::with('owner')
            ->when(! $this->option('force'), fn ($q) => $q->where(
                fn ($q) => $q->whereNull('last_synced_at')->orWhere('last_synced_at', '<', now()->subMinutes(100))
            ))
            ->get();

        foreach ($due as $sub) {
            try {
                $sync->sync($sub);
            } catch (\Throwable $e) {
                // Recorded on the subscription (last_error); one broken feed must not stop the rest.
                report_if(! $e instanceof \InvalidArgumentException, $e);
            }
        }

        $this->info("Checked {$due->count()} calendar(s).");

        return self::SUCCESS;
    }
}
