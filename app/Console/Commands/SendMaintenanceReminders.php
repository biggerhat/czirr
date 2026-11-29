<?php

namespace App\Console\Commands;

use App\Models\MaintenanceTask;
use App\Models\User;
use App\Notifications\PushAlert;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

/**
 * At 9:00 local, nudge people with chores access once when a maintenance task is a week
 * out, again the day it's due, and weekly while it's overdue.
 */
class SendMaintenanceReminders extends Command
{
    protected $signature = 'maintenance:remind {--force : Ignore the 9 am check}';

    protected $description = 'Alert about upcoming and overdue home/car maintenance';

    public function handle(): int
    {
        $sent = 0;

        User::whereNotNull('email_verified_at')->each(function (User $user) use (&$sent) {
            $today = $user->localNow()->startOfDay();
            if (! $this->option('force') && $user->localNow()->hour !== 9) {
                return;
            }
            if (! $user->can('chores.edit')) { // parents manage upkeep; kids aren't nagged
                return;
            }

            MaintenanceTask::where('user_id', $user->familyOwnerId())->get()->each(function (MaintenanceTask $t) use ($user, $today, &$sent) {
                $days = (int) $today->diffInDays($t->next_due_on->copy()->startOfDay(), false);
                $stage = match (true) {
                    $days === 7 => 'week',
                    $days === 0 => 'due',
                    $days < 0 && abs($days) % 7 === 0 => 'overdue-'.abs($days),
                    default => null,
                };
                if (! $stage || ! Cache::add("maint:{$t->id}:{$t->next_due_on->toDateString()}:{$stage}:{$user->id}", 1, now()->addDays(9))) {
                    return;
                }

                $user->notify(new PushAlert(
                    title: $t->name,
                    body: match (true) {
                        $stage === 'week' => 'Due in a week',
                        $stage === 'due' => 'Due today',
                        default => 'Overdue by '.abs($days).' days',
                    },
                    url: '/maintenance',
                    tag: "maintenance-{$t->id}",
                ));
                $sent++;
            });
        });

        $this->info("Sent {$sent} reminder(s).");

        return self::SUCCESS;
    }
}
