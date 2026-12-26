<?php

namespace App\Services;

use App\Models\Chore;
use App\Models\ChoreAssignment;
use App\Models\ChoreAssignmentHolder;
use App\Models\FamilyMember;
use App\Notifications\PushAlert;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Weekly chore rotation. A rotating chore keeps its weekday pattern; each week every assignment held by a
 * member of the chore's pool moves to the next member in the pool (the whole group shifts together).
 *
 * The assignment rows are updated in place — completions hang off them — and the previous holder is
 * recorded in chore_assignment_holders so streaks can still judge past days.
 */
class ChoreRotationService
{
    /** Rotate every chore that is due. Returns how many chores actually rotated. */
    public function rotateDue(?Carbon $now = null): int
    {
        $rotated = 0;

        Chore::where('rotates_weekly', true)->where('rotation_paused', false)->where('is_active', true)
            ->with(['user:id,timezone', 'rotationMembers:id', 'assignments'])
            ->each(function (Chore $chore) use ($now, &$rotated) {
                $local = ($now ?? now())->copy()->setTimezone($chore->user->timezone ?: 'UTC');
                $thisWeek = $local->copy()->startOfWeek(Carbon::MONDAY)->startOfDay();

                // Due once per local week; a missed Monday is caught up the next time this runs.
                if ($chore->last_rotated_on && $chore->last_rotated_on->gte($thisWeek)) {
                    return;
                }

                if ($this->rotate($chore, $local->copy()->startOfDay())) {
                    $rotated++;
                }
            });

        return $rotated;
    }

    /**
     * Who will hold the chore in the coming weeks, for the "what's next" list. It follows exactly the rule `rotate()`
     * applies (everyone from the pool moves to the next pool member, the group shifting together) but changes nothing.
     * A missed Monday is caught up on the next run, so an overdue rotation counts as "this week".
     *
     * @return list<array{week_of: string, days: list<array{day: int, names: list<string>}>}>
     */
    public function preview(Chore $chore, Carbon $localToday, int $weeks = 4): array
    {
        $chore->loadMissing(['rotationMembers:id', 'assignments.familyMember']);
        $pool = $chore->rotationMembers->pluck('id')->values()->all();
        if (! $chore->rotates_weekly || $chore->rotation_paused || count($pool) < 2) {
            return [];
        }

        $monday = $localToday->copy()->startOfWeek(Carbon::MONDAY)->startOfDay();
        $first = $chore->last_rotated_on && $chore->last_rotated_on->gte($monday) ? $monday->copy()->addWeek() : $monday;
        $names = FamilyMember::whereIn('id', $pool)->get()->mapWithKeys(fn (FamilyMember $m) => [$m->id => $m->display_name]);

        $out = [];
        for ($k = 1; $k <= $weeks; $k++) {
            $byDay = [];
            foreach ($chore->assignments as $a) {
                $i = array_search($a->family_member_id, $pool, true);
                if ($i !== false) {
                    $byDay[$a->day_of_week][] = $names[$pool[($i + $k) % count($pool)]] ?? 'Someone';
                }
            }
            ksort($byDay);
            $out[] = [
                'week_of' => $first->copy()->addWeeks($k - 1)->toDateString(),
                'days' => collect($byDay)->map(fn ($n, $day) => ['day' => (int) $day, 'names' => $n])->values()->all(),
            ];
        }

        return $out;
    }

    /** Move one chore along its pool. Returns true when any assignment changed hands. */
    public function rotate(Chore $chore, Carbon $localToday): bool
    {
        $pool = $chore->rotationMembers->pluck('id')->values()->all();
        $moves = []; // assignment id => [from, to]

        if (count($pool) >= 2) {
            foreach ($chore->assignments as $a) {
                $i = array_search($a->family_member_id, $pool, true);
                if ($i !== false) {
                    $moves[$a->id] = [$a->family_member_id, $pool[($i + 1) % count($pool)], $a->day_of_week];
                }
            }
        }

        DB::transaction(function () use ($chore, $moves, $localToday) {
            if ($moves) {
                // (chore, member, day) is unique and the shift is a cycle, so park the rows on a spare day
                // first, then drop each one onto its new member and its real day.
                ChoreAssignment::whereIn('id', array_keys($moves))->increment('day_of_week', 10);
                foreach ($moves as $id => [$from, $to, $day]) {
                    ChoreAssignment::whereKey($id)->update(['family_member_id' => $to, 'day_of_week' => $day]);
                    ChoreAssignmentHolder::create(['chore_assignment_id' => $id, 'family_member_id' => $from, 'held_until' => $localToday->toDateString()]);
                }
            }
            $chore->last_rotated_on = $localToday->copy();
            $chore->save();
        });

        $this->tellNewHolders($chore, $moves);

        return $moves !== [];
    }

    /** @param  array<int, array{0: int, 1: int, 2: int}>  $moves */
    private function tellNewHolders(Chore $chore, array $moves): void
    {
        $memberIds = collect($moves)->pluck(1)->unique();
        FamilyMember::whereIn('id', $memberIds)->with('linkedUser')->get()->each(function (FamilyMember $m) use ($chore) {
            $m->linkedUser?->notify(new PushAlert(
                'New chore this week',
                "{$chore->name} is yours this week.",
                '/my-day',
                'chore-rotation-'.$chore->id,
            ));
        });
    }
}
