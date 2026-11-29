<?php

namespace App\Services;

use App\Models\Chore;
use App\Models\Event;
use App\Models\FamilyInvite;
use App\Models\FamilyMember;
use App\Models\MealPlanEntry;
use App\Models\User;

/**
 * The first-run checklist for a new family. Only shown to people who can manage the family,
 * and only until everything is done. Each step links to where it gets done.
 */
class GetStarted
{
    /** @return list<array{key: string, label: string, hint: string, href: string, done: bool}> */
    public function steps(User $user): array
    {
        $ownerId = $user->familyOwnerId();
        $members = FamilyMember::where('user_id', $ownerId)->get(['id', 'birthdate', 'linked_user_id']);

        return [
            ['key' => 'members', 'label' => 'Add your family', 'hint' => 'Everyone who shares chores, meals and the calendar.', 'href' => '/family', 'done' => $members->count() >= 2],
            ['key' => 'birthdays', 'label' => 'Add birthdays', 'hint' => 'Get reminders, and unlock growth charts for the kids.', 'href' => '/family', 'done' => $members->whereNotNull('birthdate')->isNotEmpty()],
            ['key' => 'invite', 'label' => 'Invite someone to log in', 'hint' => 'A partner, a teen or a grandparent — each gets their own account.', 'href' => '/family', 'done' => $members->where('linked_user_id', '!=', $ownerId)->whereNotNull('linked_user_id')->isNotEmpty() || FamilyInvite::where('user_id', $ownerId)->exists()],
            ['key' => 'notifications', 'label' => 'Turn on notifications', 'hint' => 'Reminders for events, chores and bills — install the app first on iPhone.', 'href' => '/settings/notifications', 'done' => $user->pushSubscriptions()->exists()],
            ['key' => 'event', 'label' => 'Add something to the calendar', 'hint' => 'A game, an appointment, a birthday party.', 'href' => '/calendar', 'done' => Event::where('user_id', $ownerId)->whereNull('family_member_id')->whereNull('contact_id')->exists()],
            ['key' => 'chores', 'label' => 'Set up chores', 'hint' => 'Assign them by day, then watch the scoreboard fill up.', 'href' => '/chores', 'done' => Chore::where('user_id', $ownerId)->exists()],
            ['key' => 'meals', 'label' => 'Plan this week\'s dinners', 'hint' => 'Then build the grocery list in one tap.', 'href' => '/meal-plans', 'done' => MealPlanEntry::where('user_id', $ownerId)->exists()],
        ];
    }

    /** Null once all done or when the viewer isn't a manager. */
    public function for(User $user): ?array
    {
        if (! $user->can('family.edit')) {
            return null;
        }
        $steps = $this->steps($user);
        $done = count(array_filter($steps, fn ($s) => $s['done']));

        return $done === count($steps) ? null : ['steps' => $steps, 'done' => $done, 'total' => count($steps)];
    }
}
