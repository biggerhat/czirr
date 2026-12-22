<?php

namespace App\Http\Controllers;

use App\Http\Requests\Gatherings\GatheringRequest;
use App\Models\Gathering;
use App\Models\GatheringDish;
use App\Models\GatheringGuest;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Parties and get-togethers: guest list, RSVPs (also via a public link, see RsvpController) and a potluck sign-up.
 * Reuses the events.* permissions. Guests and dishes are addressed by plain ids under their gathering, never by
 * route-model binding, so each one is checked against the gathering the viewer owns.
 */
class GatheringController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $tz = $user->timezone ?: 'UTC';
        $rows = Gathering::where('user_id', $user->familyOwnerId())->withCount([
            'guests as yes_count' => fn ($q) => $q->where('status', 'yes'),
            'guests as guest_count',
        ])->orderBy('starts_at')->limit(200)->get();
        $now = now();

        $present = fn (Gathering $g) => [
            'id' => $g->id,
            'title' => $g->title,
            'when' => $g->starts_at->copy()->setTimezone($tz)->format('D, M j · g:i A'),
            'location' => $g->location,
            'yes_count' => (int) $g->getAttribute('yes_count'),
            'guest_count' => (int) $g->getAttribute('guest_count'),
        ];

        return Inertia::render('gatherings/Index', [
            'upcoming' => $rows->filter(fn (Gathering $g) => $g->starts_at->gte($now->copy()->subHours(6)))->map($present)->values(),
            'past' => $rows->filter(fn (Gathering $g) => $g->starts_at->lt($now->copy()->subHours(6)))->reverse()->take(20)->map($present)->values(),
            'can' => ['create' => $user->can('events.create')],
        ]);
    }

    public function store(GatheringRequest $request): JsonResponse
    {
        $d = $request->validated();
        $g = new Gathering(collect($d)->except('starts_local')->all());
        $g->user_id = $request->user()->familyOwnerId();
        $g->starts_at = Carbon::createFromFormat('Y-m-d\TH:i', $d['starts_local'], $request->user()->timezone ?: 'UTC')->utc();
        $g->issueToken();
        $g->save();

        return response()->json(['id' => $g->id], 201);
    }

    public function show(Request $request, Gathering $gathering): Response
    {
        $user = $request->user();
        $this->owned($request, $gathering);
        $tz = $user->timezone ?: 'UTC';
        $local = $gathering->starts_at->copy()->setTimezone($tz);
        $guests = $gathering->guests()->orderBy('name')->get();
        $dishes = $gathering->dishes()->orderBy('id')->get();
        $guestNames = $guests->pluck('name', 'id');

        return Inertia::render('gatherings/Show', [
            'gathering' => [
                'id' => $gathering->id,
                'title' => $gathering->title,
                'starts_local' => $local->format('Y-m-d\TH:i'),
                'when' => $local->format('l, M j · g:i A'),
                'location' => $gathering->location,
                'host_name' => $gathering->host_name,
                'description' => $gathering->description,
                'potluck' => $gathering->potluck,
                'rsvp_open' => $gathering->rsvp_open,
                'rsvp_url' => route('rsvp.show', $gathering->token()),
                'on_calendar' => $gathering->event_id !== null,
            ],
            'guests' => $guests->map(fn (GatheringGuest $g) => [
                'id' => $g->id, 'name' => $g->name, 'status' => $g->status, 'party_size' => $g->party_size, 'note' => $g->note, 'source' => $g->source,
            ])->values(),
            'dishes' => $dishes->map(fn (GatheringDish $d) => [
                'id' => $d->id, 'name' => $d->name, 'category' => $d->category, 'guest_id' => $d->guest_id,
                'brought_by' => $d->brought_by ?? ($d->guest_id ? $guestNames->get($d->guest_id) : null),
            ])->values(),
            'categories' => GatheringDish::CATEGORIES,
            'counts' => [
                'yes' => (int) $guests->where('status', 'yes')->sum('party_size'),
                'maybe' => (int) $guests->where('status', 'maybe')->sum('party_size'),
                'no' => $guests->where('status', 'no')->count(),
                'pending' => $guests->where('status', 'pending')->count(),
            ],
            'can' => ['create' => $user->can('events.create'), 'edit' => $user->can('events.edit'), 'delete' => $user->can('events.delete')],
        ]);
    }

    public function update(GatheringRequest $request, Gathering $gathering): JsonResponse
    {
        $this->owned($request, $gathering);
        $d = $request->validated();
        $gathering->fill(collect($d)->except('starts_local')->all());
        $gathering->starts_at = Carbon::createFromFormat('Y-m-d\TH:i', $d['starts_local'], $request->user()->timezone ?: 'UTC')->utc();
        $gathering->save();

        return response()->json(null, 204);
    }

    public function destroy(Request $request, Gathering $gathering): JsonResponse
    {
        $this->owned($request, $gathering);
        $gathering->delete();

        return response()->json(null, 204);
    }

    /** New public link (the old one stops working), e.g. after it was shared too widely. */
    public function newLink(Request $request, Gathering $gathering): JsonResponse
    {
        $this->owned($request, $gathering);
        $gathering->issueToken();
        $gathering->save();

        return response()->json(['rsvp_url' => route('rsvp.show', $gathering->token())]);
    }

    /** Put it on the family calendar (once). */
    public function toCalendar(Request $request, Gathering $gathering): JsonResponse
    {
        $this->owned($request, $gathering);
        if ($gathering->event_id === null) {
            /** @var \App\Models\Event $event */
            $event = $request->user()->familyOwner()->events()->create([
                'title' => $gathering->title,
                'description' => $gathering->description,
                'starts_at' => $gathering->starts_at,
                'ends_at' => $gathering->starts_at->copy()->addHours(2),
                'is_all_day' => false,
            ]);
            $gathering->forceFill(['event_id' => $event->id])->save();
        }

        return response()->json(['on_calendar' => true]);
    }

    public function storeGuest(Request $request, Gathering $gathering): JsonResponse
    {
        $this->owned($request, $gathering);
        abort_if($gathering->guests()->count() >= Gathering::MAX_GUESTS, 422, 'That is a lot of guests. Remove some first.');
        $d = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'status' => ['sometimes', Rule::in(GatheringGuest::STATUSES)],
            'party_size' => ['nullable', 'integer', 'min:1', 'max:20'],
            'note' => ['nullable', 'string', 'max:200'],
        ]);
        $guest = new GatheringGuest($d + ['party_size' => 1]);
        $guest->gathering_id = $gathering->id;
        $guest->source = 'host';
        $guest->save();

        return response()->json(['id' => $guest->id], 201);
    }

    public function updateGuest(Request $request, Gathering $gathering, int $guest): JsonResponse
    {
        $this->owned($request, $gathering);
        $row = $gathering->guests()->findOrFail($guest);
        $d = $request->validate([
            'name' => ['sometimes', 'string', 'max:80'],
            'status' => ['sometimes', Rule::in(GatheringGuest::STATUSES)],
            'party_size' => ['sometimes', 'integer', 'min:1', 'max:20'],
            'note' => ['nullable', 'string', 'max:200'],
        ]);
        $row->update($d);

        return response()->json(null, 204);
    }

    public function destroyGuest(Request $request, Gathering $gathering, int $guest): JsonResponse
    {
        $this->owned($request, $gathering);
        $gathering->guests()->findOrFail($guest)->delete();

        return response()->json(null, 204);
    }

    public function storeDish(Request $request, Gathering $gathering): JsonResponse
    {
        $this->owned($request, $gathering);
        abort_if($gathering->dishes()->count() >= 100, 422, 'That is plenty of dishes.');
        $d = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'category' => ['nullable', Rule::in(GatheringDish::CATEGORIES)],
            'brought_by' => ['nullable', 'string', 'max:80'],
        ]);
        $dish = new GatheringDish($d);
        $dish->gathering_id = $gathering->id;
        $dish->save();

        return response()->json(['id' => $dish->id], 201);
    }

    /** Host assigns a dish to a name, or frees it up again (both fields empty). */
    public function updateDish(Request $request, Gathering $gathering, int $dish): JsonResponse
    {
        $this->owned($request, $gathering);
        $row = $gathering->dishes()->findOrFail($dish);
        $d = $request->validate(['brought_by' => ['nullable', 'string', 'max:80']]);
        $row->forceFill(['brought_by' => $d['brought_by'] ?? null, 'guest_id' => null])->save();

        return response()->json(null, 204);
    }

    public function destroyDish(Request $request, Gathering $gathering, int $dish): JsonResponse
    {
        $this->owned($request, $gathering);
        $gathering->dishes()->findOrFail($dish)->delete();

        return response()->json(null, 204);
    }

    private function owned(Request $request, Gathering $gathering): void
    {
        abort_unless($gathering->user_id === $request->user()->familyOwnerId(), 403);
    }
}
