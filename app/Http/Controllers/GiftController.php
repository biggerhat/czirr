<?php

namespace App\Http\Controllers;

use App\Http\Requests\Gifts\GiftIdeaRequest;
use App\Models\FamilyMember;
use App\Models\GiftIdea;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Gift ideas and holiday shopping. Parents only (the `gifts.*` permissions are not given to kids): it's a surprise list. */
class GiftController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $ownerId = $user->familyOwnerId();
        $today = $user->localNow()->startOfDay();

        $gifts = GiftIdea::where('user_id', $ownerId)
            ->orderByRaw("CASE status WHEN 'given' THEN 1 ELSE 0 END")->orderByRaw('occasion_on IS NULL')->orderBy('occasion_on')->orderBy('id')
            ->limit(500)->get();

        $members = FamilyMember::where('user_id', $ownerId)->orderBy('name')->get(['id', 'name', 'nickname', 'birthdate']);

        $byId = $members->keyBy('id');

        return Inertia::render('gifts/Index', [
            'today' => $today->toDateString(),
            'members' => $members->map(fn (FamilyMember $m) => ['id' => $m->id, 'name' => $m->display_name]),
            'gifts' => $gifts->map(fn (GiftIdea $g) => [
                'id' => $g->id,
                'family_member_id' => $g->family_member_id,
                'recipient' => $g->family_member_id ? ($byId->get($g->family_member_id)->display_name ?? 'Someone') : $g->recipient_name,
                'recipient_name' => $g->recipient_name,
                'title' => $g->title,
                'occasion' => $g->occasion,
                'occasion_on' => $g->occasion_on?->toDateString(),
                'url' => $g->url,
                'price' => $g->price_cents !== null ? $g->price_cents / 100 : null,
                'status' => $g->status,
                'notes' => $g->notes,
            ])->values(),
            // Birthdays coming up that could use a gift idea.
            'birthdays' => $members->filter(fn (FamilyMember $m): bool => $m->birthdate !== null)->map(function (FamilyMember $m) use ($today) {
                $next = $m->birthdate->copy()->year($today->year)->startOfDay();
                if ($next->lt($today)) {
                    $next->addYear();
                }

                return ['member_id' => $m->id, 'name' => $m->display_name, 'on' => $next->toDateString(), 'days' => (int) $today->diffInDays($next)];
            })->filter(fn ($b) => $b['days'] <= 60)->sortBy('days')->values(),
            'can' => ['create' => $user->can('gifts.create'), 'edit' => $user->can('gifts.edit'), 'delete' => $user->can('gifts.delete')],
        ]);
    }

    public function store(GiftIdeaRequest $request): JsonResponse
    {
        $gift = $request->user()->familyOwner()->giftIdeas()->create($this->attributes($request));

        return response()->json(['id' => $gift->id], 201);
    }

    public function update(GiftIdeaRequest $request, GiftIdea $gift): JsonResponse
    {
        abort_unless($gift->user_id === $request->user()->familyOwnerId(), 403);
        $gift->update($this->attributes($request));

        return response()->json(null, 204);
    }

    /** Move a gift along (idea → bought → wrapped → given). */
    public function status(Request $request, GiftIdea $gift): JsonResponse
    {
        abort_unless($gift->user_id === $request->user()->familyOwnerId(), 403);
        $data = $request->validate(['status' => ['required', 'in:'.implode(',', GiftIdea::STATUSES)]]);
        $gift->update($data);

        return response()->json(null, 204);
    }

    public function destroy(Request $request, GiftIdea $gift): JsonResponse
    {
        abort_unless($gift->user_id === $request->user()->familyOwnerId(), 403);
        $gift->delete();

        return response()->json(null, 204);
    }

    /** @return array<string, mixed> */
    private function attributes(GiftIdeaRequest $request): array
    {
        $d = $request->validated();
        $d['price_cents'] = isset($d['price']) && $d['price'] !== '' ? (int) round((float) $d['price'] * 100) : null;
        unset($d['price']);

        // Someone in the family wins over a typed name.
        if (! empty($d['family_member_id'])) {
            $d['recipient_name'] = null;
        }

        // A birthday for a family member with a birth date defaults its date to the next one.
        if (empty($d['occasion_on']) && ! empty($d['family_member_id']) && strcasecmp((string) ($d['occasion'] ?? ''), 'birthday') === 0) {
            $birth = FamilyMember::where('user_id', $request->user()->familyOwnerId())->find($d['family_member_id'])?->birthdate;
            if ($birth) {
                $today = $request->user()->localNow()->startOfDay();
                $next = $birth->copy()->year($today->year)->startOfDay();
                $d['occasion_on'] = ($next->lt($today) ? $next->addYear() : $next)->toDateString();
            }
        }

        return $d;
    }
}
