<?php

namespace App\Console\Commands;

use App\Models\FamilyMember;
use App\Models\User;
use App\Notifications\PushAlert;
use App\Services\FamilyAlerts;
use App\Services\RideSchedule;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/** 30 minutes before a ride, tell the driver; if nobody is driving, tell the grown-ups instead. */
class SendRideReminders extends Command
{
    protected $signature = 'rides:remind';

    protected $description = 'Alert drivers shortly before a ride (or the parents if nobody is driving)';

    private const LEAD = 30;

    private const GRACE = 20;

    public function handle(RideSchedule $schedule, FamilyAlerts $alerts): int
    {
        $sent = 0;

        \App\Models\Ride::distinct()->pluck('user_id')->each(function (int $ownerId) use ($schedule, $alerts, &$sent) {
            $owner = User::find($ownerId);
            if (! $owner) {
                return;
            }
            $tz = $owner->timezone ?: 'UTC';
            $now = Carbon::now($tz);

            foreach ($schedule->occurrences($ownerId, $now->copy()->startOfDay(), 1) as $o) {
                $at = Carbon::parse("{$o['date']} {$o['time']}", $tz);
                $untilStart = $now->diffInMinutes($at, false);
                // Inside the reminder window: due <= LEAD min from now but not already more than GRACE past that moment.
                if ($untilStart > self::LEAD || $untilStart <= self::LEAD - self::GRACE || ! Cache::add("ride-remind:{$o['ride']->id}:{$o['date']}", 1, now()->addDay())) {
                    continue;
                }

                $ride = $o['ride'];
                $what = ($ride->kind === 'pickup' ? 'Pick up' : 'Drop off').' '.($ride->rider_member_id ? $ride->rider->display_name : 'everyone').' · '.$at->format('g:i A').($ride->place ? " · {$ride->place}" : '');
                $driver = $o['driver_member_id'] ? FamilyMember::with('linkedUser')->find($o['driver_member_id']) : null;

                if ($driver?->linkedUser) {
                    $driver->linkedUser->notify(new PushAlert($ride->title, $what, '/rides', "ride-{$ride->id}"));
                } elseif (! $driver) {
                    $alerts->notifyManagers($ownerId, null, new PushAlert("Nobody is driving: {$ride->title}", $what, '/rides', "ride-{$ride->id}"));
                } else {
                    continue; // a driver with no account (e.g. a grandparent) — nothing to push
                }
                $sent++;
            }
        });

        $this->info("Sent {$sent} reminder(s).");

        return self::SUCCESS;
    }
}
