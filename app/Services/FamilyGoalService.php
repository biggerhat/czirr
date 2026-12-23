<?php

namespace App\Services;

use App\Models\ChoreCompletion;
use App\Models\FamilyGoal;
use App\Models\FamilyMember;
use App\Models\User;
use App\Notifications\PushAlert;

/** Shared chore-point goals. Progress = approved chore points by anyone in the family since the goal started. */
class FamilyGoalService
{
    public function points(int $ownerId, FamilyGoal $goal): int
    {
        $memberIds = FamilyMember::where('user_id', $ownerId)->pluck('id');

        // Approved only: ChoreCompletion's global scope hides pending ones.
        return (int) ChoreCompletion::whereIn('family_member_id', $memberIds)
            ->whereCalendarDay('completed_date', '>=', $goal->starts_on->toDateString())
            ->sum('points_earned');
    }

    /**
     * The goal the family is working on now (oldest unfinished) and the last one they met in the past week.
     *
     * @return array{id: int, title: string, reward: string|null, target: int, points: int, percent: int, done: bool}|null
     */
    public function current(int $ownerId): ?array
    {
        $goal = FamilyGoal::where('user_id', $ownerId)->whereNull('completed_at')->orderBy('id')->first()
            ?? FamilyGoal::where('user_id', $ownerId)->where('completed_at', '>=', now()->subDays(7))->latest('completed_at')->first();

        return $goal ? $this->present($ownerId, $goal) : null;
    }

    /** @return array{id: int, title: string, reward: string|null, target: int, points: int, percent: int, done: bool} */
    public function present(int $ownerId, FamilyGoal $goal): array
    {
        $points = $goal->completed_at ? $goal->target_points : min($this->points($ownerId, $goal), $goal->target_points);

        return [
            'id' => $goal->id,
            'title' => $goal->title,
            'reward' => $goal->reward,
            'target' => $goal->target_points,
            'points' => $points,
            'percent' => $goal->target_points > 0 ? (int) floor($points / $goal->target_points * 100) : 100,
            'done' => $goal->completed_at !== null,
        ];
    }

    /** Mark goals that have been met (once) and tell everyone. Safe to call often. */
    public function check(int $ownerId): int
    {
        $met = 0;
        foreach (FamilyGoal::where('user_id', $ownerId)->whereNull('completed_at')->get() as $goal) {
            if ($this->points($ownerId, $goal) < $goal->target_points) {
                continue;
            }
            // The conditional update makes a double call (two ticks at once) announce only once.
            $won = FamilyGoal::where('id', $goal->id)->whereNull('completed_at')->update(['completed_at' => now()]);
            if (! $won) {
                continue;
            }
            $met++;

            $ids = FamilyMember::where('user_id', $ownerId)->whereNotNull('linked_user_id')->pluck('linked_user_id')->push($ownerId)->unique();
            $body = $goal->reward ? "You did it together! Time for: {$goal->reward}" : 'You did it together!';
            foreach (User::whereIn('id', $ids)->get() as $user) {
                $user->notify(new PushAlert("Family goal reached: {$goal->title} 🎉", $body, '/rewards', 'family-goal'));
            }
        }

        return $met;
    }
}
