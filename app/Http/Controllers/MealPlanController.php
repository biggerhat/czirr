<?php

namespace App\Http\Controllers;

use App\Enums\MealType;
use App\Models\MealPlanEntry;
use App\Models\Recipe;
use App\Services\GroceryListGenerator;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class MealPlanController extends Controller
{
    public function index(Request $request): Response
    {
        $startDate = $request->query('start')
            ? Carbon::parse($request->query('start'))->startOfDay()
            : $request->user()->localNow()->startOfWeek(Carbon::MONDAY);

        $endDate = $startDate->copy()->addDays(13)->endOfDay();

        $entries = $this->getVisibleEntries($request)
            ->whereBetween('date', [$startDate->toDateString(), $endDate->toDateString()])
            ->with('recipe:id,name,description,prep_time,cook_time,servings,difficulty')
            ->orderBy('date')
            ->orderByMealType()
            ->get();

        $recipes = $this->getVisibleRecipes($request)
            ->orderBy('name')
            ->get(['id', 'name']);

        $customMeals = $this->getVisibleEntries($request)
            ->whereNull('recipe_id')
            ->select('name', 'description')
            ->distinct()
            ->orderBy('name')
            ->get();

        $user = $request->user();

        return Inertia::render('meal-plans/Index', [
            'entries' => $entries,
            'recipes' => $recipes,
            'customMeals' => $customMeals,
            'startDate' => $startDate->toDateString(),
            'endDate' => $endDate->toDateString(),
            'can' => [
                'create' => $user->can('meal-plans.create'),
                'edit' => $user->can('meal-plans.edit'),
                'delete' => $user->can('meal-plans.delete'),
                'generateGroceryList' => $user->can('meal-plans.generate-grocery-list'),
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $ownerId = $request->user()->familyOwnerId();

        $validated = $request->validate([
            'date' => ['required', 'date'],
            'meal_type' => ['required', 'string', Rule::in(array_column(MealType::cases(), 'value'))],
            'recipe_id' => ['nullable', 'integer', Rule::exists('recipes', 'id')->where('user_id', $ownerId)],
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:20000'],
        ]);

        $owner = $request->user()->familyOwner();
        $entry = $owner->mealPlanEntries()->create($validated);
        $entry->load('recipe:id,name');

        return response()->json($entry, 201);
    }

    public function update(Request $request, MealPlanEntry $mealPlanEntry): JsonResponse
    {
        if ($mealPlanEntry->user_id !== $request->user()->familyOwnerId()) {
            abort(403);
        }

        $ownerId = $request->user()->familyOwnerId();

        $validated = $request->validate([
            'date' => ['required', 'date'],
            'meal_type' => ['required', 'string', Rule::in(array_column(MealType::cases(), 'value'))],
            'recipe_id' => ['nullable', 'integer', Rule::exists('recipes', 'id')->where('user_id', $ownerId)],
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:20000'],
        ]);

        $mealPlanEntry->update($validated);
        $mealPlanEntry->load('recipe:id,name');

        return response()->json($mealPlanEntry);
    }

    public function destroy(Request $request, MealPlanEntry $mealPlanEntry): JsonResponse
    {
        if ($mealPlanEntry->user_id !== $request->user()->familyOwnerId()) {
            abort(403);
        }

        $mealPlanEntry->delete();

        return response()->json(null, 204);
    }

    /**
     * Copy the 7 days before $start into the 7 days starting at $start.
     * Entries already present (same date, meal type and name) are skipped.
     */
    public function copyPreviousWeek(Request $request): JsonResponse
    {
        $validated = $request->validate(['start' => ['required', 'date']]);

        $target = Carbon::parse($validated['start'])->startOfDay();
        $source = $target->copy()->subDays(7);
        $owner = $request->user()->familyOwner();

        $existing = $this->getVisibleEntries($request)
            ->whereBetween('date', [$target->toDateString(), $target->copy()->addDays(6)->toDateString()])
            ->get()
            ->map(fn ($e) => $e->date->toDateString().'|'.$e->meal_type->value.'|'.mb_strtolower($e->name))
            ->flip();

        $copied = 0;
        $this->getVisibleEntries($request)
            ->whereBetween('date', [$source->toDateString(), $source->copy()->addDays(6)->toDateString()])
            ->get()
            ->each(function (MealPlanEntry $entry) use ($owner, $existing, &$copied) {
                $date = $entry->date->copy()->addDays(7);
                $key = $date->toDateString().'|'.$entry->meal_type->value.'|'.mb_strtolower($entry->name);
                if ($existing->has($key)) {
                    return;
                }
                $owner->mealPlanEntries()->create([
                    'date' => $date->toDateString(),
                    'meal_type' => $entry->meal_type,
                    'recipe_id' => $entry->recipe_id,
                    'name' => $entry->name,
                    'description' => $entry->description,
                ]);
                $copied++;
            });

        return response()->json(['copied' => $copied]);
    }

    /**
     * Dinner ideas: recipes not planned in the last 14 days, best-rated first,
     * then whichever the family hasn't made for longest.
     */
    public function suggestions(Request $request, \App\Services\DailyDigestService $digest): JsonResponse
    {
        $user = $request->user();
        $ownerId = $user->familyOwnerId();
        $cutoff = now()->subDays(14)->toDateString();
        $data = $request->validate(['date' => ['nullable', 'date_format:Y-m-d']]);

        // Is that evening busy? Any timed event from 3 pm on (the family calendar, repeating ones included).
        $tz = $user->timezone ?: 'UTC';
        $day = \Illuminate\Support\Carbon::parse($data['date'] ?? $user->localNow()->toDateString(), $tz)->startOfDay();
        $busy = collect($digest->events($ownerId, $day, $tz))
            ->contains(fn ($e) => $e['time'] !== 'All day' && \Illuminate\Support\Carbon::parse($e['time'], $tz)->hour >= 15);
        $staples = \App\Models\PantryItem::where('user_id', $ownerId)->pluck('name_key')->flip();

        $lastPlanned = MealPlanEntry::where('user_id', $ownerId)
            ->whereNotNull('recipe_id')
            ->selectRaw('recipe_id, MAX(date) as last_date')
            ->groupBy('recipe_id')
            ->pluck('last_date', 'recipe_id');

        $ratings = \App\Models\RecipeRating::selectRaw('recipe_id, AVG(rating) as avg')
            ->groupBy('recipe_id')
            ->pluck('avg', 'recipe_id');

        $ideas = $this->getVisibleRecipes($request)
            ->get(['id', 'name', 'prep_time', 'cook_time', 'ingredients'])
            ->reject(fn ($r) => ($lastPlanned[$r->id] ?? '0000') >= $cutoff)
            ->map(function ($r) use ($staples, $ratings, $lastPlanned) {
                // What the pantry doesn't cover (staples are skipped, exact match like the grocery list).
                $missing = collect((array) $r->ingredients)
                    ->filter(fn ($i) => is_array($i) && filled($i['name'] ?? null))
                    ->reject(fn ($i) => $staples->has(\App\Models\PantryItem::normalize((string) $i['name'])))
                    ->map(fn ($i) => ['name' => (string) $i['name'], 'quantity' => filled($i['quantity'] ?? null) ? (string) $i['quantity'] : null])
                    ->values();

                return [
                    'id' => $r->id,
                    'name' => $r->name,
                    'total_time' => ($r->prep_time ?? 0) + ($r->cook_time ?? 0),
                    'rating' => isset($ratings[$r->id]) ? round($ratings[$r->id], 1) : null,
                    'last_planned' => $lastPlanned[$r->id] ?? null,
                    'missing' => $missing->take(30)->all(),
                    'missing_count' => $missing->count(),
                ];
            })
            // A busy evening wants something quick (and recipes with no known time go last); otherwise best rated first.
            ->sortBy([
                fn ($a, $b) => $busy ? (($a['total_time'] ?: 999) <=> ($b['total_time'] ?: 999)) : 0,
                fn ($a, $b) => ($b['rating'] ?? 0) <=> ($a['rating'] ?? 0),
                fn ($a, $b) => $a['missing_count'] <=> $b['missing_count'],
                fn ($a, $b) => ($a['last_planned'] ?? '0000') <=> ($b['last_planned'] ?? '0000'),
            ])
            ->take(8)
            ->values();

        return response()->json(['busy' => $busy, 'ideas' => $ideas]);
    }

    public function generateGroceryList(Request $request, GroceryListGenerator $generator): JsonResponse
    {
        $validated = $request->validate([
            'start' => ['required', 'date'],
            'end' => ['required', 'date', 'after_or_equal:start'],
            'mode' => ['sometimes', 'string', 'in:create,replace'],
        ]);

        $mode = $validated['mode'] ?? 'create';

        $startDate = Carbon::parse($validated['start'])->startOfDay();
        $endDate = Carbon::parse($validated['end'])->endOfDay();

        $entries = $this->getVisibleEntries($request)
            ->whereBetween('date', [$startDate->toDateString(), $endDate->toDateString()])
            ->whereNotNull('recipe_id')
            ->with('recipe:id,ingredients')
            ->get();

        [$status, $payload] = $generator->generate($request->user(), $entries, $startDate, $endDate, $mode);

        // Planned meals with no recipe attached add nothing to the list; say which, so nobody finds out in the aisle.
        if ($status < 300) {
            $payload['no_recipe'] = $this->getVisibleEntries($request)
                ->whereBetween('date', [$startDate->toDateString(), $endDate->toDateString()])
                ->whereNull('recipe_id')->orderBy('date')->limit(8)->pluck('name')->unique()->values()->all();
        }

        return response()->json($payload, $status);
    }

    private function getVisibleEntries(Request $request)
    {
        $user = $request->user();
        $ownerId = $user->familyOwnerId();

        return MealPlanEntry::where('user_id', $ownerId);
    }

    private function getVisibleRecipes(Request $request)
    {
        $user = $request->user();
        $ownerId = $user->familyOwnerId();

        return Recipe::where('user_id', $ownerId);
    }
}
