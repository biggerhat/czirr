<?php

namespace App\Http\Controllers;

use App\Models\FamilyMember;
use App\Models\MovementChallenge;
use App\Models\MovementLog;
use App\Services\MovementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Family movement challenge: minutes tapped in plus pet walks and park visits, against a shared target. Everyone with
 * chores.view sees and logs (kids only for themselves); chores.edit sets challenges and can remove anyone's entry.
 * No weights, calories, points or per-person targets.
 */
class MovementController extends Controller
{
    public function index(Request $request, MovementService $movement): Response
    {
        $user = $request->user();
        $ownerId = $user->familyOwnerId();
        $today = $user->localNow()->startOfDay();
        $weekStart = $today->copy()->startOfWeek(\Carbon\Carbon::MONDAY);

        $movement->check($user->familyOwner());
        $names = $user->can('pets.view') && $user->can('places.view'); // otherwise automatic rows stay generic

        $entries = $movement->entries($user, $today->copy()->subDays(30)->toDateString(), $today->toDateString(), $names);
        $week = $entries->filter(fn ($e) => $e['date'] >= $weekStart->toDateString());
        $members = FamilyMember::where('user_id', $ownerId)->orderBy('name')->get(['id', 'name', 'nickname', 'color', 'avatar_path', 'updated_at', 'linked_user_id']);

        return Inertia::render('movement/Index', [
            'today' => $today->toDateString(),
            'challenge' => $movement->current($user),
            'streak' => $movement->familyStreak($user),
            'members' => $members->map(fn (FamilyMember $m) => ['id' => $m->id, 'name' => $m->display_name, 'color' => $m->color, 'avatar_url' => $m->avatar_url])->values(),
            'me' => $user->myFamilyMember()?->id,
            'week' => [
                'minutes' => (int) $week->sum('minutes'),
                'people' => $week->whereNotNull('member_id')->groupBy('member_id')->map(fn ($g) => (int) $g->sum('minutes')),
                'shared' => (int) $week->whereNull('member_id')->sum('minutes'),
            ],
            'entries' => $entries->take(60)->values(),
            'kinds' => collect(config('movement.kinds'))->map(fn ($label, $key) => ['key' => $key, 'label' => $label])->values(),
            'can' => ['edit' => $user->can('chores.edit'), 'private_weight' => ! $user->hasRole('child')],
        ]);
    }

    public function store(Request $request, MovementService $movement): JsonResponse
    {
        $user = $request->user();
        $ownerId = $user->familyOwnerId();
        $today = $user->localNow()->toDateString();

        $data = $request->validate([
            'family_member_id' => ['required', 'integer', Rule::exists('family_members', 'id')->where('user_id', $ownerId)],
            'kind' => ['required', Rule::in(array_keys((array) config('movement.kinds')))],
            'minutes' => ['required', 'integer', 'min:1', 'max:'.(int) config('movement.max_minutes')],
            'logged_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.$today, 'after_or_equal:'.$user->localNow()->subDays((int) config('movement.back_days'))->toDateString()],
            'note' => ['nullable', 'string', 'max:200'],
        ]);

        // A day only has so many hours: nobody (a child chasing the reward, say) can log more than 12 in one.
        $already = (int) MovementLog::where('user_id', $ownerId)->where('family_member_id', $data['family_member_id'])->whereCalendarDay('logged_on', $data['logged_on'])->sum('minutes');
        abort_if($already + (int) $data['minutes'] > (int) config('movement.max_per_day'), 422, 'That is more than a day has room for. Check the minutes.');

        // Like chores: only a parent can log for somebody else.
        abort_unless($user->can('chores.edit') || (int) $data['family_member_id'] === $user->myFamilyMember()?->id, 403, 'You can log your own movement.');

        $log = $user->familyOwner()->movementLogs()->make($data);
        $log->created_by = $user->id;
        $log->save();

        $movement->check($user->familyOwner());

        return response()->json(['id' => $log->id], 201);
    }

    public function destroy(Request $request, MovementLog $log): JsonResponse
    {
        $user = $request->user();
        abort_unless($log->user_id === $user->familyOwnerId() && ($user->can('chores.edit') || $log->created_by === $user->id), 403);
        $log->delete();

        return response()->json(null, 204);
    }

    public function storeChallenge(Request $request): JsonResponse
    {
        $user = $request->user();
        $today = $user->localNow()->toDateString();
        $data = $request->validate([
            'title' => ['required', 'string', 'max:100'],
            'target_minutes' => ['required', 'integer', 'min:30', 'max:100000'],
            'starts_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.$user->localNow()->subDays(7)->toDateString()],
            'ends_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:starts_on', 'after_or_equal:'.$today, 'before_or_equal:'.$user->localNow()->addYear()->toDateString()],
            'reward' => ['nullable', 'string', 'max:150'],
        ]);

        $c = $user->familyOwner()->movementChallenges()->create($data);

        return response()->json(['id' => $c->id], 201);
    }

    public function destroyChallenge(Request $request, MovementChallenge $challenge): JsonResponse
    {
        abort_unless($challenge->user_id === $request->user()->familyOwnerId(), 403);
        $challenge->delete();

        return response()->json(null, 204);
    }
}
