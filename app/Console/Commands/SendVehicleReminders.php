<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleRecord;
use App\Notifications\PushAlert;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

/** At 9:00 local, warn about vehicle jobs due in 14 or 7 days, or today. Each warning is sent once. */
class SendVehicleReminders extends Command
{
    protected $signature = 'vehicles:remind {--force : Ignore the 9 am check}';

    protected $description = 'Remind parents about oil changes, registration, insurance and other vehicle jobs that are coming due';

    /** Days before the due date that trigger a warning (0 = the day itself). */
    public const WARN_AT = [14, 7, 0];

    public function handle(): int
    {
        $sent = 0;

        User::whereNotNull('email_verified_at')->each(function (User $user) use (&$sent) {
            $now = $user->localNow();
            if ((! $this->option('force') && $now->hour !== 9) || ! $user->can('vehicles.view')) {
                return;
            }
            $today = $now->copy()->startOfDay();

            $vehicles = Vehicle::where('user_id', $user->familyOwnerId())->where('is_active', true)
                ->with('records')->get();

            foreach ($vehicles as $vehicle) {
                $records = $vehicle->records;
                foreach ($records->whereNotNull('next_due_on') as $r) {
                    /** @var VehicleRecord $r */
                    if ($r->next_due_on === null) {
                        continue;
                    }
                    // Done again since? Then that due date no longer matters.
                    if ($records->contains(fn (VehicleRecord $n) => $n->title === $r->title && $n->occurred_on->gt($r->occurred_on))) {
                        continue;
                    }
                    $days = (int) $today->diffInDays($r->next_due_on->copy()->startOfDay(), false);
                    if (! in_array($days, self::WARN_AT, true)) {
                        continue;
                    }
                    // Keyed by the due date, so logging the job again (a new date) re-arms its warnings.
                    if (! Cache::add("vehicle-reminder:{$user->id}:{$r->id}:{$r->next_due_on->toDateString()}:{$days}", 1, now()->addDays(2))) {
                        continue;
                    }
                    $user->notify(new PushAlert(
                        title: $days === 0 ? "{$r->title} is due today" : "{$r->title} is due in {$days} days",
                        body: $vehicle->name,
                        url: '/vehicles',
                        tag: "vehicle-{$r->id}",
                    ));
                    $sent++;
                }
            }
        });

        $this->info("Sent {$sent} vehicle reminder(s).");

        return self::SUCCESS;
    }
}
