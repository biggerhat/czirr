<?php

namespace App\Http\Controllers;

use App\Models\Bill;
use App\Models\BoardPost;
use App\Models\ChoreAssignment;
use App\Models\ChoreCompletion;
use App\Models\Expense;
use App\Models\FamilyList;
use App\Models\MealPlanEntry;
use App\Services\ChoreScoreService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function index(Request $request): Response|RedirectResponse
    {
        // Kid mode: children land on their own day, not the grown-ups' dashboard.
        if ($request->user()->hasRole('child') && $request->user()->can('chores.view') && $request->user()->linkedFamilyMember()) {
            return redirect('/my-day');
        }

        $today = $request->user()->localNow()->startOfDay();
        $user = $request->user();
        $ownerId = $user->familyOwnerId();
        $linkedMember = $user->linkedFamilyMember();

        $can = [
            'viewBills' => $user->can('budgeting.view'),
            'viewEvents' => $user->can('events.view'),
            'viewMeals' => $user->can('meal-plans.view'),
            'viewChores' => $user->can('chores.view'),
            'viewLists' => $user->can('lists.view'),
        ];

        $todaysBills = collect();
        if ($can['viewBills']) {
            $bills = Bill::where('user_id', $ownerId)
                ->with('category')
                ->where('is_active', true)
                ->get();

            $dueTodayBills = $bills->map(function (Bill $bill) use ($today) {
                $bill->setAttribute('next_due_date', $bill->nextDueDate($today)->toDateString());

                return $bill;
            })->filter(fn (Bill $bill) => Carbon::parse($bill->getAttribute('next_due_date'))->isSameDay($today));

            // Batch-load payment status (1 query instead of N)
            $paidBillIds = $dueTodayBills->isNotEmpty()
                ? Expense::whereIn('bill_id', $dueTodayBills->pluck('id'))
                    ->whereInMonth('date', $today->year, $today->month)
                    ->distinct()
                    ->pluck('bill_id')
                    ->flip()
                : collect();

            $todaysBills = $dueTodayBills->map(function (Bill $bill) use ($paidBillIds) {
                $bill->setAttribute('is_paid_this_month', $paidBillIds->has($bill->id));

                return $bill;
            })->sortBy('next_due_date')->values();
        }

        $todaysChores = collect();
        if ($can['viewChores']) {
            $todaysChores = ChoreAssignment::where('day_of_week', $today->dayOfWeek)
                ->whereHas('chore', fn ($q) => $q->where('user_id', $ownerId)->where('is_active', true))
                ->with(['chore', 'familyMember'])
                ->get();
        }

        // Deferred: scoring walks completions and rotation history, so let the page paint first.
        $scoreboardSummary = fn () => $can['viewChores']
            ? app(ChoreScoreService::class)->getWeeklyScores($ownerId, $user->localNow())->take(3)->values()->all()
            : [];

        $todaysMeals = collect();
        if ($can['viewMeals']) {
            $todaysMeals = MealPlanEntry::where('user_id', $ownerId)
                ->whereCalendarDay('date', $today)
                ->orderByMealType()
                ->get(['id', 'date', 'meal_type', 'name', 'recipe_id']);
        }

        $pinnedLists = collect();
        if ($can['viewLists']) {
            $pinnedListsQuery = FamilyList::visibleTo($user)->where('is_pinned', true);

            $pinnedLists = $pinnedListsQuery
                ->with(['items' => fn ($q) => $q->orderBy('is_completed')->orderBy('name')])
                ->orderBy('name')
                ->get();
        }

        // Heads-up strip: things waiting on this person.
        $pendingApprovals = 0;
        if ($can['viewChores'] && $user->can('chores.edit')) {
            $pendingApprovals = ChoreCompletion::withoutGlobalScope('approved')
                ->where('status', ChoreCompletion::PENDING)
                ->whereHas('assignment.chore', fn ($q) => $q->where('user_id', $ownerId))
                ->count();
        }

        // The viewer's own savings balance (only if they have an account with activity).
        $mySavings = null;
        $member = $user->can('chores.view') ? $user->myFamilyMember() : null;
        if ($member) {
            $entries = \App\Models\SavingsEntry::where('user_id', $ownerId)->where('family_member_id', $member->id);
            if ($entries->exists()) {
                $mySavings = round((float) $entries->sum('amount'), 2);
            }
        }

        $latestPost = null;
        if ($can['viewLists']) {
            $post = BoardPost::where('user_id', $ownerId)
                ->with('author:id,name')
                ->orderByDesc('is_pinned')
                ->latest()
                ->first();
            $latestPost = $post ? [
                'body' => \App\Support\RichText::excerpt($post->body, 140),
                'author' => $post->author?->name,
                'pinned' => $post->is_pinned,
            ] : null;
        }

        $onThisDay = fn () => ! $user->can('gallery.view') ? [] : (function () use ($ownerId, $today) {
            $storage = app(\App\Services\GalleryStorage::class);

            return \App\Models\MediaItem::where('user_id', $ownerId)->ready()->whereNotNull('thumb_path')
                ->whereMonth('taken_at', $today->month)->whereDay('taken_at', $today->day)
                ->whereYear('taken_at', '<', $today->year)
                ->orderByDesc('taken_at')->limit(8)->get()
                ->map(fn (\App\Models\MediaItem $m) => [
                    'id' => $m->id,
                    'type' => $m->type,
                    'thumb_url' => $storage->url($m, 'thumb'),
                    'years_ago' => $today->year - $m->taken_at->year,
                    'date' => $m->taken_at->toDateString(),
                ])->values()->all();
        })();

        $memoryThrowbacks = fn () => ! $user->can('memories.view') ? [] : \App\Models\Memory::where('user_id', $ownerId)
            ->whereMonth('happened_on', $today->month)->whereDay('happened_on', $today->day)
            ->whereYear('happened_on', '<', $today->year)
            ->with('speaker:id,name,nickname,birthdate')
            ->orderByDesc('happened_on')->limit(3)->get()
            ->map(fn (\App\Models\Memory $m) => [
                'id' => $m->id,
                'kind' => $m->kind,
                'title' => $m->title,
                'body' => \Illuminate\Support\Str::limit($m->body, 180),
                'who' => $m->speaker?->display_name,
                'age' => $m->speakerAge(),
                'years_ago' => $today->year - $m->happened_on->year,
            ])->values()->all();

        return Inertia::render('Dashboard', [
            'getStarted' => app(\App\Services\GetStarted::class)->for($user),
            'headsUp' => app(\App\Services\HeadsUp::class)->for($user),
            'onThisDay' => Inertia::defer(fn () => $onThisDay(), 'secondary'),
            'memoryThrowbacks' => Inertia::defer(fn () => $memoryThrowbacks(), 'secondary'),
            'pendingApprovals' => $pendingApprovals,
            'mySavings' => $mySavings,
            'latestPost' => $latestPost,
            'todaysBills' => $todaysBills,
            'todaysChores' => $todaysChores,
            'todaysMeals' => $todaysMeals,
            'pinnedLists' => $pinnedLists,
            'weather' => Inertia::defer(fn () => app(\App\Services\WeatherService::class)->forecast($user, withTides: true), 'secondary'),
            'canSetWeather' => $user->can('family.edit'),
            'weatherConfigured' => \App\Services\WeatherService::isConfigured($user->familyOwner()),
            'scoreboardSummary' => Inertia::defer(fn () => $scoreboardSummary(), 'secondary'),
            'can' => $can,
        ]);
    }
}
