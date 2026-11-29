<?php

namespace App\Http\Controllers;

use App\Models\FamilyMember;
use App\Models\GalleryPerson;
use App\Services\GalleryStorage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Create, rename (merging duplicates) and remove non-family people used in photo tags. */
class GalleryPersonController extends Controller
{
    /** Everyone who appears in photos, with a cover and a count (private albums stay hidden via MediaItem's scope). */
    public function index(Request $request, GalleryStorage $storage): Response
    {
        $ownerId = $request->user()->familyOwnerId();

        $card = function (string $kind, int $id, string $name, ?string $color, $items) use ($storage) {
            $cover = (clone $items)->ready()->whereNotNull('thumb_path')->orderByDesc('taken_at')->first();

            return [
                'kind' => $kind, 'id' => $id, 'name' => $name, 'color' => $color,
                'count' => (clone $items)->ready()->count(),
                'cover' => $cover ? $storage->url($cover, 'thumb') : null,
                'href' => '/gallery?'.($kind === 'member' ? 'person' : 'guest')."={$id}",
            ];
        };

        $cards = FamilyMember::where('user_id', $ownerId)->orderBy('name')->get()
            ->map(fn (FamilyMember $m) => $card('member', $m->id, $m->display_name, $m->color, $m->mediaItems()))
            ->concat(GalleryPerson::where('user_id', $ownerId)->orderBy('name')->get()
                ->map(fn (GalleryPerson $p) => $card('guest', $p->id, $p->name, null, $p->items())))
            ->sortByDesc('count')->values();

        return Inertia::render('gallery/People', ['people' => $cards]);
    }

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
