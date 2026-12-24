<?php

namespace App\Services;

use App\Models\ChoreCompletion;
use App\Models\FamilyMember;
use App\Models\ReadingLog;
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
     * @return array{week_of: string, week_end: string, members: list<array<string, mixed>>}
     */
    public function week(User $user, Carbon $weekStart): array
    {
        $ownerId = $user->familyOwnerId();
        $tz = $user->timezone ?: 'UTC';
        $start = $weekStart->copy()->startOfWeek(Carbon::MONDAY)->startOfDay();
        $end = $start->copy()->endOfWeek(Carbon::SUNDAY);
        $utcFrom = Carbon::parse($start->toDateString(), $tz)->startOfDay()->utc();
        $utcTo = Carbon::parse($end->toDateString(), $tz)->endOfDay()->utc();

        $members = FamilyMember::where('user_id', $ownerId)->orderBy('name')->get();
        $canChores = $user->can('chores.view');
        $canSchool = $user->can('school.view');

        $points = $canChores ? $this->scores->getWeeklyScores($ownerId, $start->copy())->keyBy('family_member_id') : collect();

        $done = collect();
        if ($canChores) {
            $done = ChoreCompletion::with('assignment.chore:id,name')
                ->whereIn('family_member_id', $members->pluck('id'))
                ->whereBetween('completed_date', [$start->toDateString(), $end->toDateString()])
                ->get()->groupBy('family_member_id');
        }

        $items = $canSchool ? SchoolItem::where('user_id', $ownerId)->get()->groupBy('family_member_id') : collect();
        $reading = $canSchool
            ? ReadingLog::where('user_id', $ownerId)->whereCalendarDay('read_on', '>=', $start->toDateString())->whereCalendarDay('read_on', '<=', $end->toDateString())->get()->groupBy('family_member_id')
            : collect();

        $out = $members->map(function (FamilyMember $m) use ($points, $done, $items, $reading, $canChores, $canSchool, $start, $end, $utcFrom, $utcTo) {
            $card = ['id' => $m->id, 'name' => $m->display_name, 'color' => $m->color, 'avatar_url' => $m->avatar_url, 'chores' => null, 'school' => null];

            if ($canChores) {
                $mine = $done->get($m->id, collect());
                $score = $points->get($m->id);
                $card['chores'] = [
                    'done' => $mine->count(),
                    'days' => $mine->pluck('completed_date')->map(fn ($d) => $d->toDateString())->unique()->count(),
                    'points' => (int) ($score['weekly_total'] ?? 0),
                    'streak' => (int) ($score['streak'] ?? 0),
                    'top' => $mine->groupBy(fn ($c) => $c->assignment?->chore?->name ?? 'A chore')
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
                ];
            }

            $card['highlight'] = $this->highlight($card);

            return $card;
        })->filter(fn ($c) => $c['chores'] !== null || $c['school'] !== null)->values()->all();

        return ['week_of' => $start->toDateString(), 'week_end' => $end->toDateString(), 'members' => $out];
    }

    /** One kind sentence about the week, or null when there is nothing to say. */
    private function highlight(array $c): ?string
    {
        $bits = [];
        if (($c['chores']['done'] ?? 0) > 0) {
            $bits[] = $c['chores']['done'].' chore'.($c['chores']['done'] === 1 ? '' : 's').' done';
        }
        if (($c['school']['reading_minutes'] ?? 0) > 0) {
            $bits[] = $c['school']['reading_minutes'].' minutes of reading';
        }
        if (count($c['school']['finished'] ?? []) > 0) {
            $n = count($c['school']['finished']);
            $bits[] = $n.' school item'.($n === 1 ? '' : 's').' finished';
        }
        if (! $bits) {
            return null;
        }

        return ucfirst($c['name'] === '' ? 'This week' : $c['name']).': '.implode(', ', $bits).'.';
    }
}
