<?php

namespace App\Services;

use App\Models\Bill;
use App\Models\MealPlanEntry;
use App\Models\SchoolItem;
use App\Models\User;
use Carbon\Carbon;

/** One screen for the Sunday-night "what's the week look like?" talk, built from data the app already has. */
class FamilyMeetingService
{
    public function __construct(private DailyDigestService $digest) {}

    /**
     * @return array{days: list<array{date: string, label: string, is_today: bool, events: list<array{title: string, time: string}>, meals: list<array{type: string, name: string}>, school: list<array{title: string, kind: string, who: string|null}>}>, bills: list<array{name: string, amount: mixed, due: string}>, birthdays: list<array{name: string, when: string, age: int|null}>}
     */
    public function week(User $user, Carbon $weekStart): array
    {
        $ownerId = $user->familyOwnerId();
        $tz = $user->timezone ?: 'UTC';
        $today = $user->localNow()->startOfDay();
        $canEvents = $user->can('events.view');
        $canMeals = $user->can('meal-plans.view');

        $meals = $canMeals
            ? MealPlanEntry::where('user_id', $ownerId)
                ->whereBetween('date', [$weekStart->toDateString(), $weekStart->copy()->addDays(6)->toDateString()])
                ->orderByMealType()->get()->groupBy(fn ($m) => $m->date->toDateString())
            : collect();

        $school = $user->can('school.view')
            ? SchoolItem::where('user_id', $ownerId)->whereNull('done_at')->with('member:id,name')
                ->whereCalendarDay('due_on', '>=', $weekStart->toDateString())
                ->whereCalendarDay('due_on', '<=', $weekStart->copy()->addDays(6)->toDateString())
                ->orderBy('due_on')->get()->groupBy(fn ($i) => $i->due_on->toDateString())
            : collect();

        $days = [];
        for ($d = 0; $d < 7; $d++) {
            $day = $weekStart->copy()->addDays($d);
            $days[] = [
                'date' => $day->toDateString(),
                'label' => $day->format('l, M j'),
                'is_today' => $day->isSameDay($today),
                'events' => $canEvents ? $this->digest->events($ownerId, $day, $tz) : [],
                'school' => $school->get($day->toDateString(), collect())
                    ->map(fn ($i) => ['title' => $i->title, 'kind' => $i->kind, 'who' => $i->member?->name])->values()->all(),
                'meals' => $meals->get($day->toDateString(), collect())
                    ->map(fn ($m) => ['type' => ucfirst($m->meal_type->value), 'name' => $m->name])->values()->all(),
            ];
        }

        $weekEnd = $weekStart->copy()->addDays(6)->endOfDay();
        $bills = $user->can('budgeting.view')
            ? Bill::where('user_id', $ownerId)->where('is_active', true)->get()
                ->map(fn (Bill $b) => [$b, $b->nextDueDate($weekStart)])
                ->filter(fn ($pair) => $pair[1]->between($weekStart, $weekEnd))
                ->sortBy(fn ($pair) => $pair[1]->timestamp)
                ->map(fn ($pair) => ['name' => $pair[0]->name, 'amount' => $pair[0]->amount, 'due' => $pair[1]->format('D, M j')])
                ->values()->all()
            : [];

        // birthdays() looks 1-7 days after the date it is given, so start the day before the week.
        $birthdays = $canEvents ? $this->digest->birthdays($ownerId, $weekStart->copy()->subDay()) : [];

        return ['days' => $days, 'bills' => $bills, 'birthdays' => $birthdays];
    }
}
