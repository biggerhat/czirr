<?php

namespace App\Services;

use App\Models\ChoreCompletion;
use App\Models\FamilyMember;
use App\Models\ReadingLog;
use App\Models\ReportCardNote;
use App\Models\SchoolItem;
use App\Models\User;
use Carbon\Carbon;

/**
 * A week at a glance for each person: chores done and points, school work finished or still open,
 * and minutes read. Everything is assembled from data the app already keeps; each section is only
 * included for viewers who may see it (chores.view / school.view).
 */
class ReportCardService
{
    public function __construct(private ChoreScoreService $scores) {}

    /**
     * @return array{kind: string, week_of: string, week_end: string, members: list<array<string, mixed>>}
     */
    public function week(User $user, Carbon $weekStart): array
    {
        $start = $weekStart->copy()->startOfWeek(Carbon::MONDAY)->startOfDay();

        return $this->build($user, $start, $start->copy()->endOfWeek(Carbon::SUNDAY), true);
    }

    /**
     * The same card for a whole calendar month. Points here are chore completions plus approved school points
     * (a week's total also folds in bonus objectives and streak bonuses, which are not tied to a day), and the
     * streak is a "right now" figure, so it is left out. Parent notes belong to weeks.
     *
     * @return array{kind: string, week_of: string, week_end: string, members: list<array<string, mixed>>}
     */
    public function month(User $user, Carbon $anyDayInMonth): array
    {
        $start = $anyDayInMonth->copy()->startOfMonth()->startOfDay();

        return $this->build($user, $start, $start->copy()->endOfMonth(), false);
    }

    /**
     * @return array{kind: string, week_of: string, week_end: string, members: list<array<string, mixed>>}
     */
    private function build(User $user, Carbon $start, Carbon $end, bool $weekly): array
    {
        $ownerId = $user->familyOwnerId();
        $tz = $user->timezone ?: 'UTC';
        $utcFrom = Carbon::parse($start->toDateString(), $tz)->startOfDay()->utc();
        $utcTo = Carbon::parse($end->toDateString(), $tz)->endOfDay()->utc();

        $members = FamilyMember::where('user_id', $ownerId)->orderBy('name')->get();
        $canChores = $user->can('chores.view');
        $canSchool = $user->can('school.view');

        $points = $canChores && $weekly ? $this->scores->getWeeklyScores($ownerId, $start->copy())->keyBy('family_member_id') : collect();
        $schoolPoints = $canSchool || $canChores ? app(SchoolPointsService::class)->totals($ownerId, $start->copy()->startOfDay(), $end->copy()->endOfDay()) : collect();
        $notes = $weekly && $canChores
            ? ReportCardNote::where('user_id', $ownerId)->whereCalendarDay('week_of', $start->toDateString())->pluck('body', 'family_member_id')
            : collect();

        $done = collect();
        if ($canChores) {
            $done = ChoreCompletion::with('assignment.chore:id,name')
                ->whereIn('family_member_id', $members->pluck('id'))
                ->whereCalendarDay('completed_date', '>=', $start->toDateString())
                ->whereCalendarDay('completed_date', '<=', $end->toDateString())
                ->get()->groupBy('family_member_id');
        }

        $moved = $canChores ? app(MovementService::class)->entries($user, $start->toDateString(), $end->toDateString(), false)->whereNotNull('member_id')->groupBy('member_id') : collect();

        $items = $canSchool ? SchoolItem::where('user_id', $ownerId)->get()->groupBy('family_member_id') : collect();
        $reading = $canSchool
            ? ReadingLog::where('user_id', $ownerId)->whereCalendarDay('read_on', '>=', $start->toDateString())->whereCalendarDay('read_on', '<=', $end->toDateString())->get()->groupBy('family_member_id')
            : collect();

        $out = $members->map(function (FamilyMember $m) use ($points, $schoolPoints, $notes, $moved, $weekly, $done, $items, $reading, $canChores, $canSchool, $start, $end, $utcFrom, $utcTo) {
            $card = ['id' => $m->id, 'name' => $m->display_name, 'color' => $m->color, 'avatar_url' => $m->avatar_url, 'chores' => null, 'school' => null, 'note' => $notes[$m->id] ?? null];

            if ($canChores) {
                $mine = $done->get($m->id, collect());
                $score = $points->get($m->id);
                $card['chores'] = [
                    'done' => $mine->count(),
                    'days' => $mine->pluck('completed_date')->map(fn ($d) => $d->toDateString())->unique()->count(),
                    'points' => $weekly ? (int) ($score['weekly_total'] ?? 0) : (int) $mine->sum('points_earned') + (int) ($schoolPoints[$m->id] ?? 0),
                    'streak' => $weekly ? (int) ($score['streak'] ?? 0) : null,
                    'moved' => ['minutes' => (int) $moved->get($m->id, collect())->sum('minutes'), 'days' => $moved->get($m->id, collect())->pluck('date')->unique()->count()],
                    'top' => $mine->groupBy(fn ($c) => $c->assignment->chore->name ?? 'A chore')
                        ->map(fn ($g, $name) => ['name' => $name, 'times' => $g->count()])
                        ->sortByDesc('times')->take(4)->values()->all(),
                ];
            }

            if ($canSchool) {
                $mineItems = $items->get($m->id, collect());
                $finished = $mineItems->filter(fn (SchoolItem $i) => $i->done_at && $i->done_at->between($utcFrom, $utcTo));
                // Due this week and still open now.
                $open = $mineItems->filter(fn (SchoolItem $i) => ! $i->done_at && $i->due_on && $i->due_on->between($start, $end));
                $logs = $reading->get($m->id, collect());
                $card['school'] = [
                    'finished' => $finished->map(fn (SchoolItem $i) => ['title' => $i->title, 'subject' => $i->subject])->values()->all(),
                    'open' => $open->map(fn (SchoolItem $i) => ['title' => $i->title, 'due_on' => $i->due_on->toDateString()])->values()->all(),
                    'reading_minutes' => (int) $logs->sum('minutes'),
                    'reading_days' => $logs->pluck('read_on')->map(fn ($d) => $d->toDateString())->unique()->count(),
                    'books' => $logs->pluck('title')->unique()->values()->take(5)->all(),
                    'points' => (int) ($schoolPoints[$m->id] ?? 0),
                ];
            }

            $card['highlight'] = $this->highlight($card, $weekly);

            return $card;
        })->filter(fn ($c) => $c['chores'] !== null || $c['school'] !== null)->values()->all();

        return ['kind' => $weekly ? 'week' : 'month', 'week_of' => $start->toDateString(), 'week_end' => $end->toDateString(), 'members' => $out];
    }

    /** One kind sentence about the week, or null when there is nothing to say. */
    private function highlight(array $c, bool $weekly = true): ?string
    {
        $bits = [];
        if (($c['chores']['done'] ?? 0) > 0) {
            $bits[] = $c['chores']['done'].' chore'.($c['chores']['done'] === 1 ? '' : 's').' done';
        }
        if (($c['chores']['moved']['minutes'] ?? 0) > 0) {
            $bits[] = $c['chores']['moved']['minutes'].' minutes of movement';
        }
        if (($c['school']['reading_minutes'] ?? 0) > 0) {
            $bits[] = $c['school']['reading_minutes'].' minutes of reading';
        }
        if (count($c['school']['finished'] ?? []) > 0) {
            $n = count($c['school']['finished']);
            $bits[] = $n.' school item'.($n === 1 ? '' : 's').' finished';
        }
        if (($c['school']['points'] ?? 0) > 0) {
            $bits[] = $c['school']['points'].' school points';
        }
        if (! $bits) {
            return null;
        }

        return ucfirst($c['name'] === '' ? ($weekly ? 'This week' : 'This month') : $c['name']).': '.implode(', ', $bits).'.';
    }
}
