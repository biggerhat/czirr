<?php

namespace App\Http\Controllers;

use App\Enums\ListType;
use App\Enums\ListVisibility;
use App\Models\FamilyList;
use App\Models\PantryItem;
use App\Models\Recipe;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Things you do with a recipe besides edit it: save a copy, shop for it. */
class RecipeActionsController extends Controller
{
    /** "Save a copy" — a starting point for a variation. The photo is not copied (it stays with the original). */
    public function duplicate(Request $request, Recipe $recipe): RedirectResponse
    {
        abort_unless($recipe->user_id === $request->user()->familyOwnerId(), 403);

        $copy = $recipe->replicate(['photo_path', 'created_at', 'updated_at']);
        $copy->name = mb_substr($recipe->name, 0, 240).' (copy)';
        $copy->user_id = $recipe->user_id;
        $copy->save();
        $copy->tags()->sync($recipe->tags()->pluck('recipe_tags.id'));

        return redirect()->route('recipes.edit', $copy);
    }

    /**
     * Put (already scaled) ingredients on a grocery list. Pantry staples and things already waiting
     * on the list are left off. `list_id` omitted starts a new "Groceries" list.
     */
    public function addToList(Request $request, Recipe $recipe): JsonResponse
    {
        $user = $request->user();
        $ownerId = $user->familyOwnerId();
        abort_unless($recipe->user_id === $ownerId, 403);

        $data = $request->validate([
            'list_id' => ['nullable', 'integer'],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.name' => ['required', 'string', 'max:255'],
            'items.*.quantity' => ['nullable', 'string', 'max:100'],
        ]);

        if (! empty($data['list_id'])) {
            $list = FamilyList::visibleTo($user)->where('user_id', $ownerId)->where('id', $data['list_id'])->first();
            if (! $list) {
                abort(403);
            }
        } else {
            $list = new FamilyList(['name' => 'Groceries', 'type' => ListType::Grocery, 'visibility' => ListVisibility::Everyone]);
            $list->user_id = $ownerId;
            $list->save();
        }

        $staples = PantryItem::where('user_id', $ownerId)->pluck('name_key')->flip();
        $waiting = array_flip($list->items()->where('is_completed', false)->pluck('name')
            ->map(fn ($n) => PantryItem::normalize($n))->all());

        $added = 0;
        $skipped = [];
        $position = ($list->items()->max('position') ?? -1) + 1;
        foreach ($data['items'] as $item) {
            $key = PantryItem::normalize($item['name']);
            if ($staples->has($key)) {
                $skipped[] = trim($item['name']);

                continue;
            }
            if (isset($waiting[$key])) {
                continue;
            }
            $list->items()->create([
                'name' => trim($item['name']),
                'quantity' => $item['quantity'] ?? null,
                'notes' => 'for '.$recipe->name,
                'position' => $position++,
            ]);
            $waiting[$key] = 1;
            $added++;
        }

        return response()->json(['list_id' => $list->id, 'list_name' => $list->name, 'added' => $added, 'skipped' => $skipped]);
    }
}
