<?php

namespace App\Http\Controllers;

use App\Models\GalleryPerson;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Create, rename (merging duplicates) and remove non-family people used in photo tags. */
class GalleryPersonController extends Controller
{
    /** Creating an existing name (any case) returns that person instead of a duplicate. */
    public function store(Request $request): JsonResponse
    {
        $owner = $request->user()->familyOwner();
        $name = trim($request->validate(['name' => ['required', 'string', 'max:60']])['name']);

        $person = GalleryPerson::where('user_id', $owner->id)->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->first();
        if (! $person) {
            $person = new GalleryPerson(['name' => $name]);
            $person->user_id = $owner->id;
            $person->save();
        }

        return response()->json(['id' => $person->id, 'name' => $person->name], 201);
    }

    public function update(Request $request, GalleryPerson $person): JsonResponse
    {
        abort_unless($person->user_id === $request->user()->familyOwnerId(), 404);
        $name = trim($request->validate(['name' => ['required', 'string', 'max:60']])['name']);

        $other = GalleryPerson::where('user_id', $person->user_id)->where('id', '!=', $person->id)
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->first();

        if ($other) {
            $other->items()->syncWithoutDetaching($person->items()->pluck('media_items.id'));
            $person->delete();

            return response()->json(['merged_into' => $other->id]);
        }

        $person->update(['name' => $name]);

        return response()->json(['merged_into' => null]);
    }

    public function destroy(Request $request, GalleryPerson $person): JsonResponse
    {
        abort_unless($person->user_id === $request->user()->familyOwnerId(), 404);
        $person->delete();

        return response()->json(null, 204);
    }
}
