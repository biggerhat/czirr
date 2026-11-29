<?php

namespace App\Services;

use App\Models\FamilyList;
use App\Models\FamilyListItem;
use App\Models\FamilyMember;
use App\Models\MaintenanceTask;
use App\Models\Medication;
use App\Models\User;

/**
 * "Things that need a person" for the dashboard: only what's actionable right now, each
 * item filtered by what the viewer is allowed to see. Empty when all is calm.
 */
class HeadsUp
{
    public function __construct(private RideSchedule $rides, private DailyDigestService $digest) {}

    /** @return list<array{key: string, text: string, href: string, tone: 'danger'|'warn'|'info'}> */
    public function for(User $user): array
    {
        $ownerId = $user->familyOwnerId();
        $now = $user->localNow();
        $today = $now->copy()->startOfDay();
        $me = FamilyMember::where('user_id', $ownerId)->where('linked_user_id', $user->id)->first();
        $items = [];

        if ($user->can('growth.view')) {
            $waiting = 0;
            $date = $today->toDateString();
            Medication::where('user_id', $ownerId)->where('is_active', true)->with('doses')->get()->each(function (Medication $m) use (&$waiting, $date, $now) {
                if (! $m->dueOn($date)) {
                    return;
                }
                foreach ($m->times as $t) {
                    $given = $m->doses->contains(fn ($d) => $d->scheduled_on->toDateString() === $date && $d->time === $t);
                    if (! $given && $t <= $now->format('H:i')) {
                        $waiting++;
                    }
                }
            });
            if ($waiting > 0) {
                $items[] = ['key' => 'meds', 'text' => $waiting === 1 ? '1 medication dose is waiting to be given' : "{$waiting} medication doses are waiting to be given", 'href' => '/health', 'tone' => 'warn'];
            }
        }

        if ($user->can('chores.view')) {
            $tasks = MaintenanceTask::where('user_id', $ownerId)->get();
            $overdue = $tasks->filter(fn ($t) => $t->next_due_on->toDateString() < $today->toDateString());
            $soon = $tasks->filter(fn ($t) => $t->next_due_on->toDateString() >= $today->toDateString() && $t->next_due_on->toDateString() <= $today->copy()->addDays(7)->toDateString());
            if ($overdue->isNotEmpty()) {
                $items[] = ['key' => 'maint-overdue', 'text' => $overdue->count() === 1 ? "{$overdue->first()->name} is overdue" : "{$overdue->count()} maintenance tasks are overdue", 'href' => '/maintenance', 'tone' => 'danger'];
            }
            if ($soon->isNotEmpty()) {
                $items[] = ['key' => 'maint-soon', 'text' => $soon->count() === 1 ? "{$soon->first()->name} is due this week" : "{$soon->count()} maintenance tasks are due this week", 'href' => '/maintenance', 'tone' => 'info'];
            }
        }

        if ($user->can('events.view')) {
            foreach ($this->rides->occurrences($ownerId, $today, 1) as $o) {
                $time = \Carbon\Carbon::parse($o['time'])->format('g:i A');
                if ($o['driver_member_id'] === null) {
                    $items[] = ['key' => "ride-{$o['ride']->id}", 'text' => "Nobody is driving {$o['ride']->title} at {$time}", 'href' => '/rides', 'tone' => 'danger'];
                } elseif ($me && $o['driver_member_id'] === $me->id) {
                    $items[] = ['key' => "ride-{$o['ride']->id}", 'text' => "You're driving {$o['ride']->title} at {$time}", 'href' => '/rides', 'tone' => 'info'];
                }
            }
            foreach ($this->digest->build($user, $now)['birthdays'] as $i => $b) {
                $items[] = ['key' => "bday-{$i}", 'text' => "{$b['name']}'s birthday is {$b['when']}".($b['age'] ? " (turns {$b['age']})" : ''), 'href' => '/calendar', 'tone' => 'info'];
            }
        }

        if ($me && $user->can('lists.view')) {
            $visible = FamilyList::visibleTo($user)->pluck('id');
            $due = FamilyListItem::where('assigned_member_id', $me->id)->whereIn('family_list_id', $visible)
                ->where('is_completed', false)->whereDate('due_on', '<=', $today->toDateString())->orderBy('due_on')->get();
            if ($due->isNotEmpty()) {
                $items[] = ['key' => 'tasks', 'text' => $due->count() === 1 ? "Your task is due: {$due->first()->name}" : "{$due->count()} of your tasks are due", 'href' => '/lists/'.$due->first()->family_list_id, 'tone' => 'warn'];
            }
        }

        return $items;
    }
}
