<?php

namespace App\Http\Controllers;

use App\Models\GalleryAlbum;
use App\Models\GalleryShare;
use App\Rules\VisibleMediaItem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Albums: create, rename/cover/privacy, reorder, delete. Photos are handled by GalleryController. */
class GalleryAlbumController extends Controller
{
    public function storeAlbum(Request $request): JsonResponse
    {
        $owner = $request->user()->familyOwner();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'description' => ['nullable', 'string', 'max:500'],
            'restricted' => ['nullable', 'boolean'],
            'member_ids' => ['nullable', 'array'],
            'member_ids.*' => ['integer', Rule::exists('family_members', 'id')->where('user_id', $owner->id)],
        ]);

        /** @var GalleryAlbum $album */
        $album = $owner->galleryAlbums()->create(Arr::only($data, ['name', 'description']) + [
            'sort_order' => (int) GalleryAlbum::where('user_id', $owner->id)->max('sort_order') + 1,
        ]);
        $album->created_by = $request->user()->id;
        $album->restricted = (bool) ($data['restricted'] ?? false);
        $album->save();
        if ($album->restricted) {
            $album->visibleMembers()->sync($data['member_ids'] ?? []);
        }

        return response()->json(['id' => $album->id], 201);
    }

    public function updateAlbum(Request $request, GalleryAlbum $album): JsonResponse
    {
        abort_unless($album->user_id === $request->user()->familyOwnerId(), 404);
        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:80'],
            'description' => ['nullable', 'string', 'max:500'],
            'cover_item_id' => ['nullable', 'integer', new VisibleMediaItem($album->user_id)],
            'restricted' => ['sometimes', 'boolean'],
            'member_ids' => ['nullable', 'array'],
            'member_ids.*' => ['integer', Rule::exists('family_members', 'id')->where('user_id', $album->user_id)],
        ]);
        $album->update(Arr::except($data, ['restricted', 'member_ids']));

        if (array_key_exists('restricted', $data) || array_key_exists('member_ids', $data)) {
            // Only the family owner or whoever made the album decides who sees it.
            abort_unless($album->canBeManagedBy($request->user()), 403);
            $album->restricted = (bool) ($data['restricted'] ?? $album->restricted);
            $album->save();
            $album->visibleMembers()->sync($album->restricted ? ($data['member_ids'] ?? $album->visibleMembers()->pluck('family_members.id')->all()) : []);

            if ($album->restricted) {
                // A public link must not outlive the album going private.
                DB::table('gallery_share_media_item')->whereIn('media_item_id', DB::table('media_items')->where('album_id', $album->id)->select('id'))->delete();
                GalleryShare::where('album_id', $album->id)->delete();
            }
        }

        return response()->json(null, 204);
    }

    public function reorderAlbums(Request $request): JsonResponse
    {
        $owner = $request->user()->familyOwner();
        $data = $request->validate(['ids' => ['required', 'array', 'max:200'], 'ids.*' => ['integer']]);

        $mine = GalleryAlbum::where('user_id', $owner->id)->whereIn('id', $data['ids'])->pluck('id')->flip();
        $position = 0;
        foreach ($data['ids'] as $id) {
            if ($mine->has($id)) {
                GalleryAlbum::whereKey($id)->update(['sort_order' => $position++]);
            }
        }

        return response()->json(null, 204);
    }

    /** Deleting an album keeps its photos (they fall back to "Unsorted"). */
    public function destroyAlbum(Request $request, GalleryAlbum $album): JsonResponse
    {
        abort_unless($album->user_id === $request->user()->familyOwnerId(), 404);
        $album->delete();

        return response()->json(null, 204);
    }
}
