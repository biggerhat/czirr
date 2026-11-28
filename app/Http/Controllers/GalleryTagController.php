<?php

namespace App\Http\Controllers;

use App\Models\GalleryTag;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Rename, merge and delete tags. */
class GalleryTagController extends Controller
{
    /** Renaming onto an existing tag merges the two (a typo fix that unites the photos). */
    public function update(Request $request, GalleryTag $tag): JsonResponse
    {
        abort_unless($tag->user_id === $request->user()->familyOwnerId(), 404);
        $data = $request->validate(['name' => ['required', 'string', 'max:40']]);
        $name = trim($data['name']);

        $other = GalleryTag::where('user_id', $tag->user_id)->where('id', '!=', $tag->id)
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->first();

        if ($other) {
            $other->items()->syncWithoutDetaching($tag->items()->pluck('media_items.id'));
            $tag->delete();

            return response()->json(['merged_into' => $other->id]);
        }

        $tag->update(['name' => $name]);

        return response()->json(['merged_into' => null]);
    }

    public function destroy(Request $request, GalleryTag $tag): JsonResponse
    {
        abort_unless($tag->user_id === $request->user()->familyOwnerId(), 404);
        $tag->delete();

        return response()->json(null, 204);
    }
}
