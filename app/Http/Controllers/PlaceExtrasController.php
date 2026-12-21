<?php

namespace App\Http\Controllers;

use App\Http\Requests\Places\PlaceLinkRequest;
use App\Http\Requests\Places\PlaceVisitRequest;
use App\Models\Place;
use App\Models\PlaceLink;
use App\Models\PlacePhoto;
use App\Models\PlaceVisit;
use App\Support\PrivatePhoto;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Everything that hangs off a place: photos, links and visits. */
class PlaceExtrasController extends Controller
{
    // ── photos (private, streamed through an authorised route) ──────────────────────────────

    public function photo(Request $request, PlacePhoto $photo): StreamedResponse
    {
        $this->owns($request, $photo->user_id);

        return PrivatePhoto::response($photo->path);
    }

    public function storePhoto(Request $request, Place $place): JsonResponse
    {
        $this->owns($request, $place->user_id);
        $request->validate(['photo' => PrivatePhoto::RULES]);
        abort_if($place->photos()->count() >= Place::MAX_PHOTOS, 422, 'This place already has '.Place::MAX_PHOTOS.' photos.');

        $photo = new PlacePhoto;
        $photo->user_id = $place->user_id;
        $photo->place_id = $place->id;
        $photo->path = PrivatePhoto::store($request->file('photo'), 'places/'.$place->user_id);
        $photo->save();

        // The first photo becomes the cover.
        if (! $place->cover_photo_id) {
            $place->forceFill(['cover_photo_id' => $photo->id])->save();
        }

        return response()->json(['id' => $photo->id, 'url' => $photo->url()], 201);
    }

    public function destroyPhoto(Request $request, PlacePhoto $photo): JsonResponse
    {
        $this->owns($request, $photo->user_id);
        $placeId = $photo->place_id;
        $photo->delete();

        // Fall back to the oldest remaining photo as the cover.
        $place = Place::find($placeId);
        if ($place && ! $place->cover_photo_id) {
            $place->forceFill(['cover_photo_id' => $place->photos()->orderBy('id')->value('id')])->save();
        }

        return response()->json(null, 204);
    }

    public function cover(Request $request, Place $place): JsonResponse
    {
        $this->owns($request, $place->user_id);
        $data = $request->validate(['photo_id' => ['required', 'integer']]);
        $photo = $place->photos()->findOrFail($data['photo_id']);
        $place->forceFill(['cover_photo_id' => $photo->id])->save();

        return response()->json(['cover_photo_id' => $photo->id]);
    }

    // ── links ─────────────────────────────────────────────────────────────────────────────────

    public function storeLink(PlaceLinkRequest $request, Place $place): JsonResponse
    {
        $this->owns($request, $place->user_id);
        abort_if($place->links()->count() >= 20, 422, 'That’s plenty of links for one place.');

        $link = $place->links()->make($request->validated());
        $link->user_id = $place->user_id;
        $link->save();

        return response()->json(['id' => $link->id, 'label' => $link->label, 'url' => $link->url], 201);
    }

    public function destroyLink(Request $request, PlaceLink $link): JsonResponse
    {
        $this->owns($request, $link->user_id);
        $link->delete();

        return response()->json(null, 204);
    }

    // ── visits ────────────────────────────────────────────────────────────────────────────────

    public function storeVisit(PlaceVisitRequest $request, Place $place): JsonResponse
    {
        $this->owns($request, $place->user_id);

        $visit = $place->visits()->make($request->validated());
        $visit->user_id = $place->user_id;
        $visit->save();

        // Going somewhere turns "want to go" into "been there".
        if ($place->status !== 'been') {
            $place->update(['status' => 'been']);
        }

        return response()->json(['id' => $visit->id, 'visited_on' => $visit->visited_on->toDateString(), 'note' => $visit->note], 201);
    }

    public function destroyVisit(Request $request, PlaceVisit $visit): JsonResponse
    {
        $this->owns($request, $visit->user_id);
        $visit->delete();

        return response()->json(null, 204);
    }

    private function owns(Request $request, int $ownerId): void
    {
        abort_unless($ownerId === $request->user()->familyOwnerId(), 403);
    }
}
