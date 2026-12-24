<?php

namespace App\Http\Controllers;

use App\Http\Requests\Places\PlaceRequest;
use App\Models\Place;
use App\Models\PlaceLink;
use App\Models\PlacePhoto;
use App\Models\PlaceVisit;
use App\Support\Distance;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PlaceController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();

        $home = $this->home($user);
        $places = Place::where('user_id', $user->familyOwnerId())
            ->withCount(['photos', 'visits'])
            ->withMax('visits', 'visited_on')
            ->orderBy('name')
            ->limit(1000)
            ->get();

        return Inertia::render('places/Index', [
            'places' => $places->map(fn (Place $p) => [
                'id' => $p->id,
                'name' => $p->name,
                'category' => $p->category,
                'status' => $p->status,
                'is_favorite' => $p->is_favorite,
                'rating' => $p->rating,
                'address' => $p->address,
                'lat' => $p->lat,
                'lon' => $p->lon,
                'distance' => $this->distance($home, $p),
                'best_for' => $p->best_for,
                'amenities' => $p->amenities ?? [],
                'cover_url' => $p->cover_photo_id ? route('places.photos.show', $p->cover_photo_id, false) : null,
                'photo_count' => $p->photos_count,
                'visit_count' => $p->visits_count,
                'last_visited' => $p->visits_max_visited_on ? substr((string) $p->visits_max_visited_on, 0, 10) : null,
            ])->values(),
            'categories' => Place::CATEGORIES,
            'amenities' => Place::AMENITIES,
            'home' => $home ? ['address' => $home['address']] : ['address' => null],
            'can' => $this->can($user) + ['home' => $user->can('family.edit')],
        ]);
    }

    public function show(Request $request, Place $place): Response
    {
        $user = $request->user();
        abort_unless($place->user_id === $user->familyOwnerId(), 403);
        $place->load(['photos', 'links', 'visits']);

        return Inertia::render('places/Show', [
            'place' => [
                'id' => $place->id,
                'name' => $place->name,
                'category' => $place->category,
                'status' => $place->status,
                'is_favorite' => $place->is_favorite,
                'rating' => $place->rating,
                'address' => $place->address,
                'lat' => $place->lat,
                'lon' => $place->lon,
                'distance' => $this->distance($this->home($user), $place),
                'best_for' => $place->best_for,
                'amenities' => $place->amenities ?? [],
                'notes' => $place->notes,
                'cover_photo_id' => $place->cover_photo_id,
            ],
            'photos' => $place->photos->sortBy('id')->map(fn (PlacePhoto $p) => ['id' => $p->id, 'url' => $p->url()])->values(),
            'links' => $place->links->sortBy('id')->map(fn (PlaceLink $l) => ['id' => $l->id, 'label' => $l->label, 'url' => $l->url])->values(),
            'visits' => $place->visits->sortByDesc(fn (PlaceVisit $v) => $v->visited_on->toDateString().'-'.str_pad((string) $v->id, 10, '0', STR_PAD_LEFT))
                ->map(fn (PlaceVisit $v) => ['id' => $v->id, 'visited_on' => $v->visited_on->toDateString(), 'note' => $v->note])->values(),
            'categories' => Place::CATEGORIES,
            'amenityOptions' => Place::AMENITIES,
            'maxPhotos' => Place::MAX_PHOTOS,
            'today' => $user->localNow()->toDateString(),
            'can' => $this->can($user),
        ]);
    }

    public function store(PlaceRequest $request): JsonResponse
    {
        $user = $request->user();

        /** @var Place $place */
        $place = $user->familyOwner()->places()->make($this->attributes($request));
        $place->author_id = $user->id;
        $place->save();

        return response()->json(['id' => $place->id], 201);
    }

    public function update(PlaceRequest $request, Place $place): JsonResponse
    {
        abort_unless($place->user_id === $request->user()->familyOwnerId(), 403);
        $place->update($this->attributes($request));

        return response()->json(['id' => $place->id]);
    }

    public function destroy(Request $request, Place $place): JsonResponse
    {
        abort_unless($place->user_id === $request->user()->familyOwnerId(), 403);
        $place->delete();

        return response()->json(null, 204);
    }

    /** @return array<string, mixed> */
    private function attributes(PlaceRequest $request): array
    {
        $data = $request->validated();
        // A rating only means something once you've been there.
        if (($data['status'] ?? null) !== 'been') {
            $data['rating'] = null;
        }
        $data['amenities'] = array_values(array_unique($data['amenities'] ?? []));

        return $data;
    }

    /** @return array{address: string|null, lat: float, lon: float}|null the family's home, when it has been set */
    private function home(\App\Models\User $user): ?array
    {
        $owner = $user->familyOwner();
        if ($owner->home_lat === null || $owner->home_lon === null) {
            return null;
        }

        return ['address' => $owner->home_address, 'lat' => (float) $owner->home_lat, 'lon' => (float) $owner->home_lon];
    }

    /** @param array{address: string|null, lat: float, lon: float}|null $home */
    private function distance(?array $home, Place $place): ?array
    {
        return $home && $place->lat !== null && $place->lon !== null ? Distance::between($home['lat'], $home['lon'], $place->lat, $place->lon) : null;
    }

    /** @return array{create: bool, edit: bool, delete: bool} */
    private function can(\App\Models\User $user): array
    {
        return [
            'create' => $user->can('places.create'),
            'edit' => $user->can('places.edit'),
            'delete' => $user->can('places.delete'),
        ];
    }
}
