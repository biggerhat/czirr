<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Notifications\PushAlert;
use App\Services\SystemHealth;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

/**
 * Mondays at 8:00 local: tell the people who run the app whether it is quietly healthy ("all green") or what needs a
 * look. Heads up only shows a stopped scheduler; this also covers backups, the queue and config smells, and the quiet
 * "all green" is what tells you the check itself is still running.
 */
class SendHealthSummary extends Command
{
    protected $signature = 'health:summary {--force : Ignore the Monday 8 am check}';

    protected $description = 'Push a weekly "all green" or "needs a look" summary to admins';

    public function handle(SystemHealth $health): int
    {
        $sent = 0;
        $snapshot = null;

        User::whereNotNull('email_verified_at')->each(function (User $user) use ($health, &$sent, &$snapshot) {
            $now = $user->localNow();
            if ((! $this->option('force') && ($now->dayOfWeekIso !== 1 || $now->hour !== 8)) || ! $user->can('roles.manage')) {
                return;
            }
            if (! Cache::add("health-summary:{$user->id}:{$now->toDateString()}", 1, now()->addDays(2))) {
                return;
            }

            $snapshot ??= $health->snapshot()['checks'];
            $bad = collect($snapshot)->where('status', '!=', 'ok');

            $user->notify(new PushAlert(
                title: $bad->isEmpty() ? 'All systems green' : ($bad->count() === 1 ? '1 thing needs a look' : "{$bad->count()} things need a look"),
                body: $bad->isEmpty()
                    ? 'Scheduler, queue, backups and settings all look healthy.'
                    : $bad->map(fn ($c) => "{$c['label']}: {$c['detail']}")->implode(' · '),
                url: '/admin/health',
                tag: 'health-summary',
            ));
            $sent++;
        });

        $this->info("Sent {$sent} health summar".($sent === 1 ? 'y' : 'ies').'.');

        return self::SUCCESS;
    }
}
