<?php

namespace App\Services;

use App\Models\FamilyMember;
use App\Models\MovementChallenge;
use App\Models\MovementLog;
use App\Models\PetLog;
use App\Models\Place;
use App\Models\PlaceVisit;
use App\Models\User;
use App\Notifications\PushAlert;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Family movement: minutes people tapped in, plus what the family already records (pet walks, visits to parks and
 * trails), which count by themselves as labelled estimates. Challenges are a shared minutes target; nothing here
 * earns points or tracks a body.
 */
class MovementService
{
    /**
     * Everything that counts between two local dates (inclusive).
     *
     * @return Collection<int, array{key: string, date: string, member_id: int|null, minutes: int, label: string, kind: string, source: string, id: int|null}>
     */
    public function entries(User $viewer, string $from, string $to, bool $nameThings = true): Collection
    {
        $ownerId = $viewer->familyOwnerId();
        $tz = $viewer->timezone ?: 'UTC';
        $out = collect();

        foreach (MovementLog::where('user_id', $ownerId)->whereCalendarDay('logged_on', '>=', $from)->whereCalendarDay('logged_on', '<=', $to)->get() as $l) {
            $out->push([
                'key' => "log-{$l->id}", 'date' => $l->logged_on->toDateString(), 'member_id' => $l->family_member_id, 'minutes' => $l->minutes,
                'label' => (string) (config("movement.kinds.{$l->kind}") ?? 'Moved').($l->note ? ': '.$l->note : ''), 'kind' => $l->kind, 'source' => 'manual', 'id' => $l->id,
            ]);
        }

        // Pet walks, credited to whoever logged them.
        $start = Carbon::parse($from, $tz)->startOfDay()->utc();
        $end = Carbon::parse($to, $tz)->endOfDay()->utc();
        $walks = PetLog::with('pet:id,name')->where('user_id', $ownerId)->where('kind', 'walk')->whereBetween('logged_at', [$start, $end])->get();
        if ($walks->isNotEmpty()) {
            $byLogin = FamilyMember::where('user_id', $ownerId)->whereNotNull('linked_user_id')->pluck('id', 'linked_user_id');
            foreach ($walks as $w) {
                $out->push([
                    'key' => "walk-{$w->id}", 'date' => $w->logged_at->copy()->setTimezone($tz)->toDateString(), 'member_id' => $byLogin[$w->logged_by] ?? null,
                    'minutes' => (int) ($w->minutes ?: config('movement.pet_walk_minutes')),
                    'label' => $nameThings ? 'Walked '.($w->pet->name ?? 'the dog') : 'A pet walk', 'kind' => 'walk', 'source' => 'pet', 'id' => null,
                ]);
            }
        }

        // Visits to parks, playgrounds, trails and water count as a family outing.
        $places = Place::where('user_id', $ownerId)->whereIn('category', (array) config('movement.outing_categories'))->pluck('name', 'id');
        if ($places->isNotEmpty()) {
            $visits = PlaceVisit::where('user_id', $ownerId)->whereIn('place_id', $places->keys())
                ->whereCalendarDay('visited_on', '>=', $from)->whereCalendarDay('visited_on', '<=', $to)->get();
            foreach ($visits as $v) {
                $out->push([
                    'key' => "visit-{$v->id}", 'date' => $v->visited_on->toDateString(), 'member_id' => null, 'minutes' => (int) config('movement.outing_minutes'),
                    'label' => $nameThings ? 'Outing: '.$places[$v->place_id] : 'A family outing', 'kind' => 'hike', 'source' => 'place', 'id' => null,
                ]);
            }
        }

        return $out->sortByDesc('date')->values();
    }

    /**
     * Days in a row (ending today, or yesterday while today is still open) on which anybody in the family moved.
     * No points and no per-person count on purpose: it is a "we kept it going" number, not a contest.
     * Looks back at most 120 days.
     */
    public function familyStreak(User $viewer): int
    {
        $today = $viewer->localNow()->startOfDay();
        $days = $this->entries($viewer, $today->copy()->subDays(120)->toDateString(), $today->toDateString(), false)
            ->where('minutes', '>', 0)->pluck('date')->unique()->flip();

        $day = $today->copy();
        if (! isset($days[$day->toDateString()])) {
            $day->subDay(); // today isn't over: don't break the streak yet
        }
        $streak = 0;
        while (isset($days[$day->toDateString()])) {
            $streak++;
            $day->subDay();
        }

        return $streak;
    }

    public function total(User $viewer, string $from, string $to): int
    {
        return (int) $this->entries($viewer, $from, $to, false)->sum('minutes');
    }

    /** @return array{id: int, title: string, reward: string|null, target: int, minutes: int, percent: int, done: bool, starts_on: string, ends_on: string, days_left: int}|null */
    public function current(User $viewer): ?array
    {
        $ownerId = $viewer->familyOwnerId();
        $today = $viewer->localNow()->toDateString();
        $c = MovementChallenge::where('user_id', $ownerId)->whereNull('completed_at')->whereCalendarDay('ends_on', '>=', $today)->orderBy('ends_on')->first()
            ?? MovementChallenge::where('user_id', $ownerId)->where(fn ($q) => $q->where('completed_at', '>=', now()->subDays(7))->orWhere(fn ($q) => $q->whereNull('completed_at')->whereCalendarDay('ends_on', '>=', Carbon::parse($today)->subDays(7)->toDateString())))
                ->latest('ends_on')->first();

        return $c ? $this->present($viewer, $c, $today) : null;
    }

    /** @return array{id: int, title: string, reward: string|null, target: int, minutes: int, percent: int, done: bool, starts_on: string, ends_on: string, days_left: int} */
    public function present(User $viewer, MovementChallenge $c, string $today): array
    {
        $minutes = $c->completed_at ? $c->target_minutes : min($this->total($viewer, $c->starts_on->toDateString(), $c->ends_on->toDateString()), $c->target_minutes);

        return [
            'id' => $c->id, 'title' => $c->title, 'reward' => $c->reward, 'target' => $c->target_minutes, 'minutes' => $minutes,
            'percent' => $c->target_minutes > 0 ? (int) floor($minutes / $c->target_minutes * 100) : 100, 'done' => $c->completed_at !== null,
            'starts_on' => $c->starts_on->toDateString(), 'ends_on' => $c->ends_on->toDateString(),
            'days_left' => max(0, (int) Carbon::parse($today)->diffInDays($c->ends_on, false)),
        ];
    }

    /** Announce challenges that have been met (once) to the whole family. Safe to call often. */
    public function check(User $owner): int
    {
        $met = 0;
        foreach (MovementChallenge::where('user_id', $owner->id)->whereNull('completed_at')->get() as $c) {
            if ($this->total($owner, $c->starts_on->toDateString(), $c->ends_on->toDateString()) < $c->target_minutes) {
                continue;
            }
            // The conditional update makes two taps at once announce only once.
            if (! MovementChallenge::where('id', $c->id)->whereNull('completed_at')->update(['completed_at' => now()])) {
                continue;
            }
            $met++;

            $ids = FamilyMember::where('user_id', $owner->id)->whereNotNull('linked_user_id')->pluck('linked_user_id')->push($owner->id)->unique();
            $body = $c->reward ? "You moved {$c->target_minutes} minutes together! Time for: {$c->reward}" : "You moved {$c->target_minutes} minutes together!";
            foreach (User::whereIn('id', $ids)->get() as $user) {
                $user->notify(new PushAlert("Movement challenge done: {$c->title} 🎉", $body, '/movement', 'movement-challenge'));
            }
        }

        return $met;
    }
}
