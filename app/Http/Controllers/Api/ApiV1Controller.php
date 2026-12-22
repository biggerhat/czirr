<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\FamilyList;
use App\Models\FamilyMember;
use App\Models\Pet;
use App\Models\PetLog;
use App\Models\User;
use App\Notifications\PushAlert;
use App\Services\DailyDigestService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * The few things worth doing from outside the app: read today, add a list item, log a pet activity.
 * Everything runs as the token's owner (AuthenticateApiToken), scoped to their family.
 */
class ApiV1Controller extends Controller
{
    /** What people say vs. the stored kinds ("fed" → feeding). */
    private const PET_ALIASES = ['fed' => 'feeding', 'feed' => 'feeding', 'walked' => 'walk', 'walk' => 'walk', 'pottied' => 'potty', 'played' => 'play', 'groomed' => 'groom', 'bathed' => 'bath', 'watered' => 'water'];

    public function today(Request $request, DailyDigestService $digest): JsonResponse
    {
        return response()->json($digest->build($request->user()));
    }

    public function addListItem(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->can('lists.edit'), 403, 'Your account cannot edit lists.');

        $data = $request->validate([
            'list' => ['required', 'string', 'max:255'],
            'item' => ['required', 'string', 'max:255'],
            'quantity' => ['nullable', 'string', 'max:100'],
        ]);

        $lists = FamilyList::visibleTo($user)
            ->when(ctype_digit($data['list']), fn ($q) => $q->where('id', (int) $data['list']), fn ($q) => $q->whereRaw('lower(name) = ?', [mb_strtolower(trim($data['list']))]))
            ->get();

        if ($lists->isEmpty()) {
            return response()->json(['message' => "No list called \"{$data['list']}\"."], 404);
        }
        if ($lists->count() > 1) {
            return response()->json(['message' => "More than one list is called \"{$data['list']}\"; use its id.", 'ids' => $lists->pluck('id')], 422);
        }

        /** @var FamilyList $list */
        $list = $lists->first();
        /** @var \App\Models\FamilyListItem $item */
        $item = $list->items()->create([
            'name' => trim($data['item']),
            'quantity' => $data['quantity'] ?? null,
            'position' => ($list->items()->max('position') ?? -1) + 1,
        ]);

        return response()->json(['list' => $list->name, 'item' => ['id' => $item->id, 'name' => $item->name]], 201);
    }

    public function logPet(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->can('pets.create'), 403, 'Your account cannot log pet activity.');

        $request->merge(['kind' => self::PET_ALIASES[mb_strtolower((string) $request->input('kind'))] ?? $request->input('kind')]);
        $data = $request->validate([
            'pet' => ['required', 'string', 'max:255'],
            'kind' => ['required', Rule::in(PetLog::KINDS)],
            'minutes' => ['nullable', 'integer', 'min:1', 'max:1440'],
            'notes' => ['nullable', 'string', 'max:300'],
        ]);

        $pets = Pet::where('user_id', $user->familyOwnerId())
            ->when(ctype_digit($data['pet']), fn ($q) => $q->where('id', (int) $data['pet']), fn ($q) => $q->whereRaw('lower(name) = ?', [mb_strtolower(trim($data['pet']))]))
            ->get();

        if ($pets->isEmpty()) {
            return response()->json(['message' => "No pet called \"{$data['pet']}\"."], 404);
        }
        if ($pets->count() > 1) {
            return response()->json(['message' => "More than one pet is called \"{$data['pet']}\"; use its id.", 'ids' => $pets->pluck('id')], 422);
        }

        /** @var Pet $pet */
        $pet = $pets->first();
        $log = $pet->logs()->make(['kind' => $data['kind'], 'minutes' => $data['minutes'] ?? null, 'notes' => $data['notes'] ?? null, 'logged_at' => now()]);
        $log->user_id = $pet->user_id;
        $log->logged_by = $user->id;
        $log->save();

        return response()->json(['pet' => $pet->name, 'kind' => $log->kind, 'id' => $log->id], 201);
    }

    /** An incoming webhook: tell everyone in the family something happened (garage left open, package arrived…). */
    public function notify(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->can('family.edit'), 403, 'Only a parent account can send family notifications.');

        $data = $request->validate([
            'title' => ['required', 'string', 'max:80'],
            'body' => ['nullable', 'string', 'max:240'],
        ]);

        $ownerId = $user->familyOwnerId();
        $ids = FamilyMember::where('user_id', $ownerId)->whereNotNull('linked_user_id')->pluck('linked_user_id')->push($ownerId)->unique();
        $recipients = User::whereIn('id', $ids)->get();

        foreach ($recipients as $recipient) {
            $recipient->notify(new PushAlert(title: $data['title'], body: $data['body'] ?? '', url: '/dashboard', tag: 'webhook'));
        }

        return response()->json(['sent_to' => $recipients->count()], 202);
    }
}
