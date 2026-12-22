<?php

namespace App\Http\Controllers;

use App\Enums\FamilyRole;
use App\Models\FamilyMember;
use App\Models\Ride;
use App\Services\RideSchedule;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Who's driving whom, when. Reads: events.view · manage rides: events.create/edit/delete · anyone can take a ride for themselves. */
class RideController extends Controller
{
    public function __construct(private RideSchedule $schedule) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        $ownerId = $user->familyOwnerId();
        $today = $user->localNow()->startOfDay();

        $members = FamilyMember::where('user_id', $ownerId)->orderBy('name')->get();
        $name = fn (?int $id) => $id ? $members->firstWhere('id', $id)?->display_name : null;
        $me = $members->firstWhere('linked_user_id', $user->id);

        // Fairness at a glance: drives in the last 8 weeks for every parent (zeros included) and anyone else who drove.
        $drives = $this->schedule->tally($ownerId, $today, 56);
        $tally = $members
            ->filter(fn (FamilyMember $m) => $m->role === FamilyRole::Parent || isset($drives[$m->id]))
            ->map(fn (FamilyMember $m) => ['member_id' => $m->id, 'name' => $m->display_name, 'drives' => $drives[$m->id] ?? 0])
            ->sortByDesc('drives')->values();

        return Inertia::render('rides/Index', [
            'tally' => $tally,
            'upcoming' => $this->schedule->occurrences($ownerId, $today, 14)->map(fn ($o) => [
                'ride_id' => $o['ride']->id,
                'date' => $o['date'],
                'time' => $o['time'],
                'title' => $o['ride']->title,
                'kind' => $o['ride']->kind,
                'place' => $o['ride']->place,
                'rider' => $name($o['ride']->rider_member_id),
                'driver_member_id' => $o['driver_member_id'],
                'driver' => $name($o['driver_member_id']),
                'overridden' => $o['overridden'],
            ])->values(),
            'rides' => Ride::where('user_id', $ownerId)->orderBy('day_of_week')->orderBy('time')->get()->map(fn (Ride $r) => [
                ...$r->only(['id', 'title', 'kind', 'day_of_week', 'time', 'rider_member_id', 'driver_member_id', 'place', 'notes']),
                'starts_on' => $r->starts_on->toDateString(),
                'ends_on' => $r->ends_on?->toDateString(),
            ])->values(),
            'members' => $members->map(fn (FamilyMember $m) => ['id' => $m->id, 'name' => $m->display_name])->values(),
            'myMemberId' => $me?->id,
            'today' => $today->toDateString(),
            'can' => [
                'create' => $user->can('events.create'),
                'edit' => $user->can('events.edit'),
                'delete' => $user->can('events.delete'),
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $ride = $request->user()->familyOwner()->rides()->create($this->validated($request));

        return response()->json(['id' => $ride->id], 201);
    }

    public function update(Request $request, Ride $ride): JsonResponse
    {
        $this->authorizeRide($request, $ride);
        $ride->update($this->validated($request));

        return response()->json(['id' => $ride->id]);
    }

    public function destroy(Request $request, Ride $ride): JsonResponse
    {
        $this->authorizeRide($request, $ride);
        $ride->delete();

        return response()->json(null, 204);
    }

    /**
     * Change who drives on one date. Parents can set anyone; everyone else can only take it
     * themselves (or hand back one they were driving).
     */
    public function driver(Request $request, Ride $ride): JsonResponse
    {
        $this->authorizeRide($request, $ride);
        $user = $request->user();
        $ownerId = $user->familyOwnerId();

        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
            'driver_member_id' => ['present', 'nullable', 'integer', Rule::exists('family_members', 'id')->where('user_id', $ownerId)],
            'reset' => ['sometimes', 'boolean'],
        ]);
        abort_unless($ride->runsOn($data['date']), 422, 'That ride does not run on this date.');

        if (! $user->can('events.edit')) {
            $mine = FamilyMember::where('user_id', $ownerId)->where('linked_user_id', $user->id)->value('id');
            $current = $this->schedule->occurrences($ownerId, \Illuminate\Support\Carbon::parse($data['date']), 1)->firstWhere('ride.id', $ride->id);
            $takingIt = $data['driver_member_id'] !== null && $data['driver_member_id'] === $mine;
            $handingBack = $data['driver_member_id'] === null && $mine !== null && ($current['driver_member_id'] ?? null) === $mine;
            abort_unless($takingIt || $handingBack, 403);
        }

        if ($data['reset'] ?? false) {
            $ride->overrides()->whereCalendarDay('date', $data['date'])->delete();
        } else {
            $ride->overrides()->whereCalendarDay('date', $data['date'])->delete();
            $ride->overrides()->create(['date' => $data['date'], 'driver_member_id' => $data['driver_member_id']]);
        }

        return response()->json(['ok' => true]);
    }

    private function authorizeRide(Request $request, Ride $ride): void
    {
        abort_unless($ride->user_id === $request->user()->familyOwnerId(), 403);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        $member = Rule::exists('family_members', 'id')->where('user_id', $request->user()->familyOwnerId());

        return $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'kind' => ['required', Rule::in(['dropoff', 'pickup'])],
            'day_of_week' => ['required', 'integer', 'between:0,6'],
            'time' => ['required', 'date_format:H:i'],
            'rider_member_id' => ['nullable', 'integer', $member],
            'driver_member_id' => ['nullable', 'integer', $member],
            'place' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:255'],
            'starts_on' => ['required', 'date'],
            'ends_on' => ['nullable', 'date', 'after_or_equal:starts_on'],
        ]);
    }
}
