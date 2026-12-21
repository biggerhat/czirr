<?php

namespace App\Http\Controllers;

use App\Models\ChoreCompletion;
use App\Models\Event;
use App\Models\MealPlanEntry;
use App\Models\MediaItem;
use App\Models\Memory;
use App\Models\Place;
use App\Models\PlaceVisit;
use App\Models\Recipe;
use App\Services\GalleryStorage;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/** A look back at the year: photos, chores, meals, events. Each section needs the matching view permission. */
class YearInReviewController extends Controller
{
    public function __invoke(Request $request, GalleryStorage $storage): Response
    {
        $user = $request->user();
        $ownerId = $user->familyOwnerId();
        $thisYear = $user->localNow()->year;
        $year = min(max((int) $request->query('year', $thisYear), 2000), $thisYear);
        $from = Carbon::create($year, 1, 1)->startOfDay();
        $to = $from->copy()->endOfYear();

        $data = ['year' => $year, 'years' => range($thisYear, max($thisYear - 6, 2000))];

        if ($user->can('gallery.view')) {
            $base = MediaItem::where('user_id', $ownerId)->ready()->whereBetween(DB::raw('COALESCE(taken_at, created_at)'), [$from, $to]);
            $byMonth = (clone $base)->get(['id', 'taken_at', 'created_at', 'type'])
                ->groupBy(fn (MediaItem $i) => ($i->taken_at ?? $i->created_at)->month)->map->count();
            $topMonth = $byMonth->sortDesc()->keys()->first();

            $data['gallery'] = [
                'photos' => (clone $base)->where('type', 'image')->count(),
                'videos' => (clone $base)->where('type', 'video')->count(),
                'busiest_month' => $topMonth ? Carbon::create($year, (int) $topMonth, 1)->format('F') : null,
                'highlights' => (clone $base)->where('is_favorite', true)->where('type', 'image')->inRandomOrder()->limit(6)->get()
                    ->map(fn (MediaItem $i) => ['id' => $i->id, 'thumb_url' => $storage->url($i, 'thumb'), 'name' => $i->original_name])->values(),
            ];
        }

        if ($user->can('chores.view')) {
            $rows = ChoreCompletion::whereBetween('completed_date', [$from->toDateString(), $to->toDateString()])
                ->join('family_members', 'family_members.id', '=', 'chore_completions.family_member_id')
                ->where('family_members.user_id', $ownerId)
                ->selectRaw('family_members.name as name, COUNT(*) as done, SUM(chore_completions.points_earned) as points')
                ->groupBy('family_members.id', 'family_members.name')->orderByDesc('done')->get();

            $data['chores'] = [
                'completed' => (int) $rows->sum('done'),
                'points' => (int) $rows->sum('points'),
                'leaders' => $rows->take(3)->map(fn ($r) => ['name' => $r->getAttribute('name'), 'done' => (int) $r->getAttribute('done')])->values(),
            ];
        }

        if ($user->can('meal-plans.view')) {
            $entries = MealPlanEntry::where('meal_plan_entries.user_id', $ownerId)->whereBetween('meal_plan_entries.date', [$from->toDateString(), $to->toDateString()]);
            $top = (clone $entries)->whereNotNull('meal_plan_entries.recipe_id')->join('recipes', 'recipes.id', '=', 'meal_plan_entries.recipe_id')
                ->selectRaw('recipes.name as name, COUNT(*) as n')->groupBy('recipes.id', 'recipes.name')->orderByDesc('n')->limit(5)->get();

            $data['meals'] = [
                'planned' => (clone $entries)->count(),
                'top_recipes' => $top->map(fn ($r) => ['name' => $r->getAttribute('name'), 'times' => (int) $r->getAttribute('n')])->values(),
                'new_recipes' => $user->can('recipes.view')
                    ? Recipe::where('user_id', $ownerId)->whereBetween('created_at', [$from, $to])->count()
                    : null,
            ];
        }

        if ($user->can('events.view')) {
            $data['events'] = [
                'count' => Event::where('user_id', $ownerId)->whereNull('recurring_event_id')->whereNull('rrule')->whereBetween('starts_at', [$from, $to])->count(),
            ];
        }

        $fromDay = $from->toDateString().' 00:00:00';
        $toDay = $to->toDateString().' 23:59:59';

        if ($user->can('memories.view')) {
            $entries = Memory::where('user_id', $ownerId)->whereBetween('happened_on', [$fromDay, $toDay]);
            $kinds = (clone $entries)->selectRaw('kind, COUNT(*) as n')->groupBy('kind')->pluck('n', 'kind');

            $data['memories'] = [
                'quotes' => (int) ($kinds['quote'] ?? 0),
                'moments' => (int) ($kinds['memory'] ?? 0),
                'milestones' => (int) ($kinds['milestone'] ?? 0),
                // The newest few: stable between page loads, unlike a random pick.
                'highlights' => (clone $entries)->where('kind', 'quote')->with('speaker:id,name,nickname,birthdate')
                    ->orderByDesc('happened_on')->orderByDesc('id')->limit(4)->get()
                    ->map(fn (Memory $m) => [
                        'text' => Str::limit($m->body, 140),
                        'who' => $m->speaker ? $m->speaker->display_name : null,
                        'age' => $m->speakerAge(),
                    ])->values(),
            ];
        }

        if ($user->can('places.view')) {
            $visits = PlaceVisit::where('place_visits.user_id', $ownerId)->whereBetween('place_visits.visited_on', [$fromDay, $toDay]);
            $top = (clone $visits)->join('places', 'places.id', '=', 'place_visits.place_id')
                ->selectRaw('places.id as id, places.name as name, COUNT(*) as n')
                ->groupBy('places.id', 'places.name')->orderByDesc('n')->orderBy('places.name')->limit(3)->get();

            $data['places'] = [
                'visits' => (clone $visits)->count(),
                'visited' => (clone $visits)->distinct()->count('place_visits.place_id'),
                'added' => Place::where('user_id', $ownerId)->whereBetween('created_at', [$from, $to])->count(),
                'top' => $top->map(fn ($r) => ['id' => (int) $r->getAttribute('id'), 'name' => $r->getAttribute('name'), 'visits' => (int) $r->getAttribute('n')])->values(),
            ];
        }

        return Inertia::render('YearInReview', $data);
    }
}
