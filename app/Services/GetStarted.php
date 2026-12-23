<?php

namespace App\Services;

use App\Models\Chore;
use App\Models\Event;
use App\Models\FamilyDocument;
use App\Models\FamilyInfoEntry;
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
    /**
     * `optional` steps are suggestions for newer features: they are listed (and tick off), but never count
     * towards "all done", so a family that already finished the checklist doesn't get it back.
     *
     * @return list<array{key: string, label: string, hint: string, href: string, done: bool, optional: bool}>
     */
    public function steps(User $user): array
    {
        $ownerId = $user->familyOwnerId();
        $members = FamilyMember::where('user_id', $ownerId)->get(['id', 'birthdate', 'linked_user_id']);

        $steps = [
            ['key' => 'members', 'label' => 'Add your family', 'hint' => 'Everyone who shares chores, meals and the calendar.', 'href' => '/family', 'optional' => false, 'done' => $members->count() >= 2],
            ['key' => 'birthdays', 'label' => 'Add birthdays', 'hint' => 'Get reminders, and unlock growth charts for the kids.', 'href' => '/family', 'optional' => false, 'done' => $members->whereNotNull('birthdate')->isNotEmpty()],
            ['key' => 'invite', 'label' => 'Invite someone to log in', 'hint' => 'A partner, a teen or a grandparent — each gets their own account.', 'href' => '/family', 'optional' => false, 'done' => $members->where('linked_user_id', '!=', $ownerId)->whereNotNull('linked_user_id')->isNotEmpty() || FamilyInvite::where('user_id', $ownerId)->exists()],
            ['key' => 'notifications', 'label' => 'Turn on notifications', 'hint' => 'Reminders for events, chores and bills — install the app first on iPhone.', 'href' => '/settings/notifications', 'optional' => false, 'done' => $user->pushSubscriptions()->exists()],
            ['key' => 'event', 'label' => 'Add something to the calendar', 'hint' => 'A game, an appointment, a birthday party.', 'href' => '/calendar', 'optional' => false, 'done' => Event::where('user_id', $ownerId)->whereNull('family_member_id')->whereNull('contact_id')->exists()],
            ['key' => 'chores', 'label' => 'Set up chores', 'hint' => 'Assign them by day, then watch the scoreboard fill up.', 'href' => '/chores', 'optional' => false, 'done' => Chore::where('user_id', $ownerId)->exists()],
            ['key' => 'meals', 'label' => 'Plan this week\'s dinners', 'hint' => 'Then build the grocery list in one tap.', 'href' => '/meal-plans', 'optional' => false, 'done' => MealPlanEntry::where('user_id', $ownerId)->exists()],
        ];

        $owner = $user->familyOwner();
        $steps[] = ['key' => 'weather', 'label' => 'Add your town for the weather', 'hint' => 'The forecast on your dashboard, in the daily email and when planning a visit.', 'href' => '/dashboard', 'optional' => true, 'done' => filled($owner->weather_location)];
        $steps[] = ['key' => 'holidays', 'label' => 'Show public holidays on the calendar', 'hint' => 'Open the calendar, tap the filter icon, then "Holidays…" and pick your country.', 'href' => '/calendar', 'optional' => true, 'done' => filled($owner->holiday_country)];
        $steps[] = ['key' => 'info', 'label' => 'Fill in the family cheat sheet', 'hint' => 'Wi-Fi, doctors, allergies and emergency contacts for babysitters and grandparents.', 'href' => '/info', 'optional' => true, 'done' => FamilyInfoEntry::where('user_id', $ownerId)->exists()];
        if ($user->can('documents.view')) {
            $steps[] = ['key' => 'documents', 'label' => 'Keep important documents safe', 'hint' => 'Passports, insurance cards and more, with reminders before they expire.', 'href' => '/documents', 'optional' => true, 'done' => FamilyDocument::where('user_id', $ownerId)->exists()];
        }

        return $steps;
    }

    /** Null once all done or when the viewer isn't a manager. */
    public function for(User $user): ?array
    {
        if (! $user->can('family.edit')) {
            return null;
        }
        $steps = $this->steps($user);
        $required = array_filter($steps, fn ($s) => ! $s['optional']);
        $done = count(array_filter($required, fn ($s) => $s['done']));

        return $done === count($required) ? null : ['steps' => $steps, 'done' => $done, 'total' => count($required)];
    }
}
