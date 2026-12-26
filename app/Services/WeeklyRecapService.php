<?php

namespace App\Services;

use App\Models\ChoreCompletion;
use App\Models\Expense;
use App\Models\FamilyMember;
use App\Models\MealPlanEntry;
use App\Models\MediaItem;
use App\Models\SavingsGoal;
use App\Models\User;
use Carbon\Carbon;

class WeeklyRecapService
{
    public function __construct(private ChoreScoreService $scores, private DailyDigestService $digest, private ReportCardService $reportCards) {}

    /** @return array{leaders: list<array{name: string, points: int}>, chores_done: int, bills_paid: int, bills_total: float, meals_next_week: int, goals_reached: list<array{who: string, goal: string}>, photos_added: int, ahead: list<array{day: string, title: string, time: string}>, birthdays: list<array{name: string, when: string, age: int|null}>, pets?: list<array{name: string, walks: int, minutes: int, due: list<string>}>, quotes?: list<array{who: string, age: string|null, text: string}>, idea?: array{id: int, name: string, best_for: string|null}|null, report?: list<string>, movement?: array{minutes: int, challenge: array{title: string, percent: int, done: bool}|null}|null} */
    public function build(User $user, ?Carbon $now = null): array
    {
        $ownerId = $user->familyOwnerId();
        $today = Carbon::instance($now ?? now())->setTimezone($user->timezone ?: 'UTC')->startOfDay();
        $weekStart = $today->copy()->startOfWeek(Carbon::MONDAY);

        $canChores = $user->can('chores.view');
        $leaders = $canChores
            ? $this->scores->getWeeklyScores($ownerId, $weekStart)
                ->filter(fn ($s) => $s['weekly_total'] > 0)
                ->take(3)
                ->map(fn ($s) => ['name' => $s['name'], 'points' => $s['weekly_total']])
                ->values()->all()
            : [];

        $choresDone = $canChores
            ? ChoreCompletion::whereHas('familyMember', fn ($q) => $q->where('user_id', $ownerId))
                ->whereCalendarDay('completed_date', '>=', $weekStart->toDateString())
                ->whereCalendarDay('completed_date', '<=', $weekStart->copy()->endOfWeek(Carbon::SUNDAY)->toDateString())
                ->count()
            : 0;

        $bills = $user->can('budgeting.view')
            ? Expense::where('user_id', $ownerId)->whereNotNull('bill_id')
                ->whereBetween('date', [$weekStart->toDateString(), $today->toDateString()])
            : null;

        $nextMonday = $weekStart->copy()->addWeek();
        $weekEnd = $weekStart->copy()->endOfWeek(Carbon::SUNDAY);
        $timezone = $user->timezone ?: 'UTC';

        $goals = [];
        if ($canChores) {
            $reached = SavingsGoal::where('user_id', $ownerId)
                ->whereBetween('reached_at', [$weekStart->copy()->utc(), $weekEnd->copy()->endOfDay()->utc()])
                ->get();
            $names = FamilyMember::whereIn('id', $reached->pluck('family_member_id'))->get()->keyBy('id');
            $goals = $reached->map(fn ($g) => [
                'who' => $names->get($g->family_member_id)->display_name ?? 'Someone',
                'goal' => $g->name,
            ])->all();
        }

        $ahead = [];
        $birthdays = [];
        if ($user->can('events.view')) {
            for ($d = 0; $d < 7 && count($ahead) < 8; $d++) {
                $day = $nextMonday->copy()->addDays($d);
                foreach ($this->digest->events($ownerId, $day, $timezone) as $e) {
                    $ahead[] = ['day' => $day->format('D'), 'title' => $e['title'], 'time' => $e['time']];
                }
            }
            $birthdays = $this->digest->birthdays($ownerId, $nextMonday->copy()->subDay());
        }

        return [
            'leaders' => $leaders,
            'chores_done' => $choresDone,
            'bills_paid' => $bills?->count() ?? 0,
            'bills_total' => (float) ($bills?->sum('amount') ?? 0),
            'meals_next_week' => $user->can('meal-plans.view')
                ? MealPlanEntry::where('user_id', $ownerId)
                    ->whereBetween('date', [$nextMonday->toDateString(), $nextMonday->copy()->addDays(6)->toDateString()])
                    ->count()
                : 0,
            'goals_reached' => $goals,
            'photos_added' => $user->can('gallery.view')
                ? MediaItem::ready()->where('user_id', $ownerId)
                    ->whereBetween('created_at', [$weekStart->copy()->utc(), $weekEnd->copy()->endOfDay()->utc()])
                    ->count()
                : 0,
            'ahead' => array_slice($ahead, 0, 8),
            'birthdays' => $birthdays,
            'idea' => $user->can('places.view') ? $this->placeIdea($ownerId, $nextMonday) : null,
            'quotes' => $user->can('memories.view') ? $this->quotes($ownerId, $weekStart, $weekEnd) : [],
            'report' => $user->can('chores.view') ? $this->reportLines($user, $weekStart) : [],
            'movement' => $user->can('chores.view') ? $this->movement($user, $weekStart, $weekEnd) : null,
            'pets' => $user->can('pets.view') ? $this->pets($ownerId, $weekStart, $weekEnd, $nextMonday) : [],
        ];
    }

    /**
     * A place to try next week: a favourite or wish-list spot. Chosen by the week number, so everyone
     * in the family gets the same idea and it rotates through the list week by week.
     *
     * @return array{id: int, name: string, best_for: string|null}|null
     */
    private function placeIdea(int $ownerId, Carbon $nextMonday): ?array
    {
        $candidates = \App\Models\Place::where('user_id', $ownerId)
            ->where(fn ($q) => $q->where('status', 'want')->orWhere('is_favorite', true))
            ->orderBy('id')->get(['id', 'name', 'best_for']);
        if ($candidates->isEmpty()) {
            return null;
        }

        $pick = $candidates[($nextMonday->isoWeekYear * 53 + $nextMonday->isoWeek) % $candidates->count()];

        return ['id' => $pick->id, 'name' => $pick->name, 'best_for' => $pick->best_for];
    }

    /**
     * Things the kids said this week (newest first, a handful at most).
     *
     * @return list<array{who: string, age: string|null, text: string}>
     */
    private function quotes(int $ownerId, Carbon $weekStart, Carbon $weekEnd): array
    {
        return \App\Models\Memory::where('user_id', $ownerId)->where('kind', 'quote')
            ->whereBetween('happened_on', [$weekStart->toDateString().' 00:00:00', $weekEnd->toDateString().' 23:59:59'])
            ->with('speaker:id,name,nickname,birthdate')
            ->orderByDesc('happened_on')->orderByDesc('id')->limit(5)->get()
            ->map(fn (\App\Models\Memory $m) => [
                'who' => $m->speaker ? $m->speaker->display_name : 'Someone',
                'age' => $m->speakerAge(),
                'text' => \Illuminate\Support\Str::limit($m->body, 200),
            ])->all();
    }

    /**
     * Per active pet: walks logged this week and vet items falling due next week.
     *
     * @return list<array{name: string, walks: int, minutes: int, due: list<string>}>
     */
    private function pets(int $ownerId, Carbon $weekStart, Carbon $weekEnd, Carbon $nextMonday): array
    {
        $from = $weekStart->copy()->utc();
        $to = $weekEnd->copy()->endOfDay()->utc();

        return \App\Models\Pet::where('user_id', $ownerId)->where('is_active', true)->orderBy('name')->get()->map(function (\App\Models\Pet $p) use ($from, $to, $nextMonday) {
            $walks = \App\Models\PetLog::where('pet_id', $p->id)->where('kind', 'walk')->whereBetween('logged_at', [$from, $to]);

            return [
                'name' => $p->name,
                'walks' => (clone $walks)->count(),
                'minutes' => (int) (clone $walks)->sum('minutes'),
                'due' => \App\Models\PetRecord::where('pet_id', $p->id)
                    ->whereBetween('next_due_on', [$nextMonday->toDateString().' 00:00:00', $nextMonday->copy()->addDays(6)->toDateString().' 23:59:59'])
                    ->orderBy('next_due_on')->pluck('title')->all(),
            ];
        })->filter(fn (array $p) => $p['walks'] > 0 || $p['due'] !== [])->values()->all();
    }

    /** @return array{minutes: int, challenge: array{title: string, percent: int, done: bool}|null}|null null = nobody moved and no challenge */
    private function movement(User $user, Carbon $weekStart, Carbon $weekEnd): ?array
    {
        $service = app(MovementService::class);
        $minutes = $service->total($user, $weekStart->toDateString(), $weekEnd->toDateString());
        $c = $service->current($user);
        if ($minutes === 0 && ! $c) {
            return null;
        }

        return ['minutes' => $minutes, 'challenge' => $c ? ['title' => $c['title'], 'percent' => $c['percent'], 'done' => $c['done']] : null];
    }

    /**
     * One kind line per person ("Sam: 6 chores done, 90 minutes of reading."), from the report card.
     *
     * @return list<string>
     */
    private function reportLines(User $user, Carbon $weekStart): array
    {
        return collect($this->reportCards->week($user, $weekStart)['members'])
            ->pluck('highlight')->filter()->values()->all();
    }

    public function isEmpty(array $recap): bool
    {
        return $recap['leaders'] === [] && $recap['chores_done'] === 0 && $recap['bills_paid'] === 0
            && $recap['goals_reached'] === [] && $recap['photos_added'] === 0 && $recap['ahead'] === [] && $recap['birthdays'] === [] && ($recap['quotes'] ?? []) === [];
    }
}
