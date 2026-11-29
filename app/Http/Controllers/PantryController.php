<?php

namespace App\Http\Controllers;

use App\Models\PantryItem;
use App\Models\Recipe;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PantryController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();

        return Inertia::render('pantry/Index', [
            'items' => PantryItem::where('user_id', $user->familyOwnerId())
                ->orderBy('name')->get(['id', 'name']),
            'can' => ['edit' => $user->can('meal-plans.edit')],
        ]);
    }

    /** Accepts one `name` or a list of `names` (used by the quick-add chips). */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required_without:names', 'string', 'max:100'],
            'names' => ['required_without:name', 'array', 'max:50'],
            'names.*' => ['nullable', 'string', 'max:100'],
        ]);

        $owner = $request->user()->familyOwner();
        $added = 0;

        foreach ($data['names'] ?? [$data['name']] as $name) {
            $name = trim((string) $name);
            if ($name === '') {
                continue;
            }
            $key = PantryItem::normalize($name);
            if ($key === '' || $owner->pantryItems()->where('name_key', $key)->exists()) {
                continue;
            }
            $owner->pantryItems()->create(['name' => $name]);
            $added++;
        }

        return response()->json(['added' => $added], 201);
    }

    /**
     * "What can I cook?" — recipes ranked by how many of their ingredients are already at home:
     * staples (exact match, as for grocery lists) plus whatever the user typed that they have today
     * (whole-word match, so "chicken" covers "chicken breast"). Suggestions only; shopping lists stay exact.
     */
    public function cookWith(Request $request): JsonResponse
    {
        $user = $request->user();
        $data = $request->validate(['have' => ['nullable', 'string', 'max:500']]);

        $terms = collect(explode(',', (string) ($data['have'] ?? '')))
            ->map(fn ($t) => PantryItem::normalize($t))->filter()->unique()->take(20)->values();
        $staples = PantryItem::where('user_id', $user->familyOwnerId())->pluck('name_key')->flip();

        $results = Recipe::where('user_id', $user->familyOwnerId())->get(['id', 'name', 'ingredients', 'prep_time', 'cook_time'])
            ->map(function (Recipe $r) use ($terms, $staples) {
                $names = collect((array) $r->ingredients)->pluck('name')->filter()->values();
                $usesToday = 0;
                $missing = $names->reject(function (string $n) use ($terms, $staples, &$usesToday) {
                    $key = PantryItem::normalize($n);
                    if ($staples->has($key)) {
                        return true;
                    }
                    foreach ($terms as $t) {
                        if (preg_match('/\b'.preg_quote($t, '/').'\b/u', $key)) {
                            $usesToday++;

                            return true;
                        }
                    }

                    return false;
                })->values();

                return [
                    'id' => $r->id, 'name' => $r->name, 'total' => $names->count(), 'uses' => $usesToday,
                    'missing' => $missing->take(6)->all(), 'missing_count' => $missing->count(),
                    'minutes' => ($r->prep_time ?? 0) + ($r->cook_time ?? 0),
                ];
            })
            ->filter(fn ($r) => $r['total'] > 0 && ($terms->isEmpty() || $r['uses'] > 0))
            ->sortBy([['missing_count', 'asc'], ['uses', 'desc']])
            ->take(10)->values();

        return response()->json($results);
    }

    public function destroy(Request $request, PantryItem $pantryItem): JsonResponse
    {
        abort_unless($pantryItem->user_id === $request->user()->familyOwnerId(), 403);

        $pantryItem->delete();

        return response()->json(null, 204);
    }
}
