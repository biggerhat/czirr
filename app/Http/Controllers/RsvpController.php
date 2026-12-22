<?php

namespace App\Http\Controllers;

use App\Models\Gathering;
use App\Models\GatheringDish;
use App\Models\GatheringGuest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The public RSVP page behind an unguessable link (no login). It shows only what the host chose to share — the
 * title, time, place, a host name and the potluck list — never guest names or anything about the family.
 * Answering again with the same name updates that answer.
 */
class RsvpController extends Controller
{
    public function show(string $token): Response
    {
        $g = $this->find($token);
        $tz = $g->owner->timezone ?: 'UTC';

        return Inertia::render('rsvp/Show', [
            'token' => $token,
            'closed' => ! $g->rsvp_open,
            'party' => [
                'title' => $g->title,
                'when' => $g->starts_at->copy()->setTimezone($tz)->format('l, F j · g:i A'),
                'location' => $g->location,
                'host_name' => $g->host_name,
                'description' => $g->description,
                'potluck' => $g->potluck,
            ],
            'dishes' => $g->potluck ? $g->dishes()->orderBy('id')->get()->map(fn (GatheringDish $d) => [
                'id' => $d->id, 'name' => $d->name, 'category' => $d->category, 'taken' => $d->isTaken(),
            ])->values() : [],
            'categories' => GatheringDish::CATEGORIES,
        ]);
    }

    public function respond(Request $request, string $token): JsonResponse
    {
        $g = $this->find($token);
        abort_unless($g->rsvp_open, 422, 'This RSVP is closed.');

        $d = $request->validate([
            'name' => ['required', 'string', 'min:1', 'max:80'],
            'status' => ['required', Rule::in(['yes', 'no', 'maybe'])],
            'party_size' => ['nullable', 'integer', 'min:1', 'max:20'],
            'note' => ['nullable', 'string', 'max:200'],
            'dish_id' => ['nullable', 'integer'],
            'new_dish' => ['nullable', 'string', 'max:80'],
            'new_dish_category' => ['nullable', Rule::in(GatheringDish::CATEGORIES)],
        ]);
        $name = trim($d['name']);

        $guest = $g->guests()->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->first();
        if (! $guest) {
            abort_if($g->guests()->count() >= Gathering::MAX_GUESTS, 422, 'This party is full.');
            $guest = new GatheringGuest;
            $guest->gathering_id = $g->id;
            $guest->source = 'link';
        }
        $guest->fill(['name' => $name, 'status' => $d['status'], 'party_size' => $d['party_size'] ?? 1, 'note' => $d['note'] ?? null])->save();

        if ($g->potluck) {
            // Stepping out (or changing your mind) frees what you had claimed.
            if ($d['status'] === 'no') {
                $g->dishes()->where('guest_id', $guest->id)->update(['guest_id' => null]);
            } elseif (! empty($d['dish_id'])) {
                $dish = $g->dishes()->find($d['dish_id']);
                abort_if($dish === null, 422, 'That dish is no longer on the list.');
                abort_if($dish->isTaken() && $dish->guest_id !== $guest->id, 422, 'Someone already claimed that one.');
                $dish->forceFill(['guest_id' => $guest->id, 'brought_by' => null])->save();
            }
            if ($d['status'] !== 'no' && ! empty($d['new_dish']) && $g->dishes()->count() < 100) {
                $dish = new GatheringDish(['name' => trim($d['new_dish']), 'category' => $d['new_dish_category'] ?? null]);
                $dish->gathering_id = $g->id;
                $dish->guest_id = $guest->id;
                $dish->save();
            }
        }

        return response()->json(['saved' => true]);
    }

    private function find(string $token): Gathering
    {
        $g = Gathering::with('owner:id,timezone')->where('rsvp_token_hash', hash('sha256', $token))->first();
        abort_if($g === null, 404);

        return $g;
    }
}
