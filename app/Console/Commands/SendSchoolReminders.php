<?php

namespace App\Console\Commands;

use App\Models\SchoolItem;
use App\Models\User;
use App\Notifications\PushAlert;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

/** At 7:00 local, tell people what is past due, due today or due tomorrow at school. One alert a day per person. */
class SendSchoolReminders extends Command
{
    protected $signature = 'school:remind {--force : Ignore the 7 am check}';

    protected $description = 'Remind the family about homework and forms that are due';

    public function handle(): int
    {
        $sent = 0;

        User::whereNotNull('email_verified_at')->each(function (User $user) use (&$sent) {
            $now = $user->localNow();
            if ((! $this->option('force') && $now->hour !== 7) || ! $user->can('school.view')) {
                return;
            }
            $today = $now->copy()->startOfDay();
            if (! Cache::add("school-reminder:{$user->id}:{$today->toDateString()}", 1, now()->addDay())) {
                return;
            }

            $items = SchoolItem::with('member:id,name,nickname')->where('user_id', $user->familyOwnerId())
                ->whereNull('done_at')->whereNotNull('due_on')
                ->whereCalendarDay('due_on', '<=', $today->copy()->addDay()->toDateString())
                ->orderBy('due_on')->limit(20)->get();
            if ($items->isEmpty()) {
                return;
            }

            $lines = $items->take(3)->map(function (SchoolItem $i) use ($today) {
                $when = $i->due_on->toDateString() < $today->toDateString() ? 'past due' : ($i->due_on->isSameDay($today) ? 'due today' : 'due tomorrow');

                return "{$i->member->display_name}: {$i->title} ({$when})";
            })->implode(' · ');

            $user->notify(new PushAlert(
                title: $items->count() === 1 ? '1 school thing needs attention' : "{$items->count()} school things need attention",
                body: $lines.($items->count() > 3 ? ' …' : ''),
                url: '/school',
                tag: 'school-due',
            ));
            $sent++;
        });

        $this->info("Sent {$sent} school reminder(s).");

        return self::SUCCESS;
    }
}
