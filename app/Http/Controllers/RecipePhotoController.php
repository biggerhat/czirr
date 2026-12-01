<?php

namespace App\Http\Controllers;

use App\Models\Recipe;
use App\Support\PrivatePhoto;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** A recipe's own photo (e.g. a snapshot of grandma's card), private on the gallery disk. */
class RecipePhotoController extends Controller
{
    public function store(Request $request, Recipe $recipe): JsonResponse
    {
        abort_unless($recipe->user_id === $request->user()->familyOwnerId(), 403);
        $request->validate(['photo' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:8192']]);

        $old = $recipe->photo_path;
        $recipe->photo_path = PrivatePhoto::store($request->file('photo'), 'recipes/'.$recipe->user_id);
        $recipe->save();
        PrivatePhoto::delete($old);

        return response()->json(['photo_url' => $recipe->fresh()->photo_url], 201);
    }

    public function show(Request $request, Recipe $recipe): StreamedResponse
    {
        abort_unless($recipe->user_id === $request->user()->familyOwnerId(), 403);

        return PrivatePhoto::response($recipe->photo_path);
    }

    public function destroy(Request $request, Recipe $recipe): JsonResponse
    {
        abort_unless($recipe->user_id === $request->user()->familyOwnerId(), 403);

        PrivatePhoto::delete($recipe->photo_path);
        $recipe->photo_path = null;
        $recipe->save();

        return response()->json(null, 204);
    }
}
