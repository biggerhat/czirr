<?php

namespace App\Console\Commands;

use App\Models\FamilyMember;
use App\Models\HealthRecord;
use App\Models\User;
use App\Notifications\PushAlert;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

/** At 9:00 local, warn about check-ups and vaccines due in 30 or 7 days, or today. Each warning is sent once. */
class SendHealthReminders extends Command
{
    protected $signature = 'health:remind {--force : Ignore the 9 am check}';

    protected $description = 'Remind parents about check-ups, vaccines and dental visits that are coming due';

    public const WARN_AT = [30, 7, 0];

    public function handle(): int
    {
        $sent = 0;

        User::whereNotNull('email_verified_at')->each(function (User $user) use (&$sent) {
            $now = $user->localNow();
            if ((! $this->option('force') && $now->hour !== 9) || ! $user->can('growth.edit')) {
                return; // parents (who record and act on these) get the reminders, not kids
            }
            $today = $now->copy()->startOfDay();
            $ownerId = $user->familyOwnerId();
            $names = FamilyMember::where('user_id', $ownerId)->get()->keyBy('id');

            foreach (HealthRecord::openDue(HealthRecord::where('user_id', $ownerId)->get()) as $r) {
                if ($r->next_due_on === null) {
                    continue;
                }
                $days = (int) $today->diffInDays($r->next_due_on->copy()->startOfDay(), false);
                if (! in_array($days, self::WARN_AT, true)) {
                    continue;
                }
                if (! Cache::add("health-reminder:{$user->id}:{$r->id}:{$r->next_due_on->toDateString()}:{$days}", 1, now()->addDays(2))) {
                    continue;
                }
                $who = $names->get($r->family_member_id)->display_name ?? 'Someone';
                $user->notify(new PushAlert(
                    title: $days === 0 ? "{$r->title} is due today" : "{$r->title} is due in {$days} days",
                    body: $who,
                    url: '/health-records',
                    tag: "health-{$r->id}",
                ));
                $sent++;
            }
        });

        $this->info("Sent {$sent} health reminder(s).");

        return self::SUCCESS;
    }
}
