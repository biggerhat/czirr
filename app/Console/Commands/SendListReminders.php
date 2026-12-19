<?php

namespace App\Console\Commands;

use App\Models\FamilyList;
use App\Models\FamilyListItem;
use App\Models\FamilyMember;
use App\Models\User;
use App\Notifications\PushAlert;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

/** At 9:00 local, tell each person about open list items assigned to them that are due today or overdue. */
class SendListReminders extends Command
{
    protected $signature = 'lists:remind {--force : Ignore the 9 am check}';

    protected $description = 'Alert people about due and overdue list items assigned to them';

    public function handle(): int
    {
        $sent = 0;

        User::whereNotNull('email_verified_at')->each(function (User $user) use (&$sent) {
            // (linkedFamilyMember() skips an owner's own entry, so look in this user's family directly.)
            $member = FamilyMember::where('linked_user_id', $user->id)->where('user_id', $user->familyOwnerId())->first();
            $now = $user->localNow();
            if (! $member || (! $this->option('force') && $now->hour !== 9) || ! $user->can('lists.view')) {
                return;
            }

            $visibleListIds = FamilyList::visibleTo($user)->pluck('id');

            $items = FamilyListItem::where('assigned_member_id', $member->id)
                ->whereIn('family_list_id', $visibleListIds)
                ->where('is_completed', false)
                ->whereCalendarDay('due_on', '<=', $now->toDateString())
                ->orderBy('due_on')->get();

            if ($items->isEmpty() || ! Cache::add("list-reminder:{$user->id}:{$now->toDateString()}", 1, now()->addDay())) {
                return;
            }

            $user->notify(new PushAlert(
                title: $items->count() === 1 ? '1 task due' : "{$items->count()} tasks due",
                body: $items->take(3)->pluck('name')->implode(' · ').($items->count() > 3 ? ' …' : ''),
                url: '/lists/'.$items->first()->family_list_id,
                tag: 'list-due',
            ));
            $sent++;
        });

        $this->info("Sent {$sent} reminder(s).");

        return self::SUCCESS;
    }
}
