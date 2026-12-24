<?php

namespace App\Http\Controllers;

use App\Models\FamilyMember;
use App\Models\NatureSighting;
use App\Services\NatureService;
use App\Services\WeatherService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

/**
 * Nature bingo: the species most often seen near home this month (iNaturalist), ticked off as the family spots
 * them. Kids hold lists.view/create, so everyone can play. Names and photos always come from the server's own lookup.
 */
class NatureController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $owner = $user->familyOwner();
        $ownerId = $user->familyOwnerId();

        return Inertia::render('games/Nature', [
            'configured' => WeatherService::isConfigured($owner),
            'location' => $owner->weather_location,
            'groups' => collect(NatureService::GROUPS)->map(fn ($g, $key) => ['key' => $key, 'label' => $g[0]])->values(),
            'members' => FamilyMember::where('user_id', $ownerId)->orderBy('name')->get(['id', 'name'])->values(),
            'me' => $user->myFamilyMember()?->id,
            'lifeList' => NatureSighting::where('user_id', $ownerId)->count(),
            'canSet' => $user->can('family.edit'),
        ]);
    }

    public function species(Request $request, NatureService $nature): JsonResponse
    {
        $user = $request->user();
        $group = (string) $request->validate(['group' => ['required', Rule::in(array_keys(NatureService::GROUPS))]])['group'];

        try {
            $list = $nature->species($user->familyOwner(), $group, $user->localNow()->month);
        } catch (RuntimeException) {
            return response()->json(['message' => "Couldn't get the nearby species just now. Try again in a moment."], 503);
        }

        $seen = NatureSighting::where('user_id', $user->familyOwnerId())->whereIn('taxon_id', array_column($list, 'id'))->with('member:id,name')->get()->keyBy('taxon_id');

        return response()->json(['species' => array_map(fn ($s) => $s + [
            'seen_on' => $seen->get($s['id'])?->seen_on->toDateString(),
            'seen_by' => $seen->get($s['id'])?->member?->name,
        ], $list)]);
    }

    /** Sets (never flips) whether a species has been spotted. */
    public function sighting(Request $request, NatureService $nature): JsonResponse
    {
        $user = $request->user();
        $ownerId = $user->familyOwnerId();
        $d = $request->validate([
            'taxon_id' => ['required', 'integer', 'min:1'],
            'group' => ['required', Rule::in(array_keys(NatureService::GROUPS))],
            'seen' => ['required', 'boolean'],
            'family_member_id' => ['nullable', 'integer', Rule::exists('family_members', 'id')->where('user_id', $ownerId)],
        ]);

        $existing = NatureSighting::where('user_id', $ownerId)->where('taxon_id', $d['taxon_id'])->first();
        if (! $d['seen']) {
            $existing?->delete();

            return response()->json(['seen' => false]);
        }
        if ($existing) {
            return response()->json(['seen' => true]);
        }

        try {
            $species = collect($nature->species($user->familyOwner(), $d['group'], $user->localNow()->month))->firstWhere('id', $d['taxon_id']);
        } catch (RuntimeException) {
            return response()->json(['message' => 'Try again in a moment.'], 503);
        }
        abort_if($species === null, 422, 'That species is not on this month\'s list.');
        abort_if(NatureSighting::where('user_id', $ownerId)->count() >= 2000, 422, 'The life list is full.');

        $row = new NatureSighting([
            'taxon_id' => $species['id'], 'group' => $d['group'], 'name' => $species['name'], 'scientific' => $species['scientific'],
            'photo_url' => $species['photo'], 'family_member_id' => $d['family_member_id'] ?? $user->myFamilyMember()?->id,
            'seen_on' => $user->localNow()->toDateString(),
        ]);
        $row->user_id = $ownerId;
        $row->save();

        return response()->json(['seen' => true, 'seen_on' => $row->seen_on->toDateString()], 201);
    }
}
