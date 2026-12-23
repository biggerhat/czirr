<?php

namespace App\Http\Controllers;

use App\Http\Requests\Vault\VaultItemRequest;
use App\Models\DocumentAccessLog;
use App\Models\FamilyMember;
use App\Models\User;
use App\Models\VaultEmergency;
use App\Models\VaultItem;
use App\Models\VaultKey;
use App\Services\VaultService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

/** The family password vault (parents only: it reuses `documents.*`, which the child role doesn't hold). */
class VaultController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $ownerId = $user->familyOwnerId();
        $exists = VaultService::exists($ownerId);
        $has = $exists && VaultService::hasKey($user);
        $key = $has ? VaultService::key($request) : null;

        $props = [
            'state' => ! $exists ? 'none' : (! $has ? 'nokey' : ($key !== null ? 'unlocked' : 'locked')),
            'idleMinutes' => (int) config('vault.idle_minutes'),
            'items' => [],
            'people' => [],
            'me' => $user->id,
            'emergency' => $this->emergency($user, $ownerId, $exists),
        ];

        if ($key !== null) {
            $props['items'] = VaultItem::where('user_id', $ownerId)->orderBy('id')->get()->map(function (VaultItem $i) use ($key) {
                $d = VaultService::openItem($key, $i);

                return $d === null ? null : [
                    'id' => $i->id,
                    'title' => (string) ($d['title'] ?? ''),
                    'username' => $d['username'] ?? null,
                    'password' => $d['password'] ?? null,
                    'url' => $d['url'] ?? null,
                    'notes' => $d['notes'] ?? null,
                    'updated_at' => $i->updated_at?->toIso8601String(),
                ];
            })->filter()->values()->all();

            $withKey = VaultKey::where('user_id', $ownerId)->pluck('member_user_id')->all();
            $props['people'] = $this->parents($user)->map(fn (User $u) => [
                'id' => $u->id, 'name' => $u->name, 'has_access' => in_array($u->id, $withKey, true),
            ])->values()->all();
        }

        return Inertia::render('vault/Index', $props);
    }

    /**
     * What the page needs to know about emergency access, for this viewer.
     *
     * @return array{configured: bool, grantee_name: string|null, wait_days: int|null, is_grantee: bool, has_key: bool, request: array{available_at: string, ready: bool}|null}
     */
    private function emergency(User $user, int $ownerId, bool $exists): array
    {
        $row = $exists ? VaultEmergency::where('user_id', $ownerId)->first() : null;

        return [
            'configured' => $row !== null,
            'grantee_name' => $row ? User::find($row->grantee_user_id)?->name : null,
            'wait_days' => $row?->wait_days,
            'is_grantee' => $row !== null && $row->grantee_user_id === $user->id,
            'has_key' => $exists && VaultService::hasKey($user),
            'request' => $row?->available_at ? ['available_at' => $row->available_at->toIso8601String(), 'ready' => $row->available_at->lte(now())] : null,
        ];
    }

    public function setup(Request $request): JsonResponse
    {
        $data = $request->validate(['pin' => ['required', 'string', 'min:6', 'max:100']]);
        abort_if(VaultService::exists($request->user()->familyOwnerId()), 409, 'The family already has a vault.');

        VaultService::create($request->user(), $data['pin']);
        VaultService::unlock($request, $request->user(), $data['pin']);
        DocumentAccessLog::note($request->user(), 'Password vault created', 'vault_created');

        return response()->json(['next' => $request->session()->pull('vault_next')], 201);
    }

    public function unlock(Request $request): JsonResponse
    {
        $data = $request->validate(['pin' => ['required', 'string', 'max:100']]);

        try {
            $ok = VaultService::unlock($request, $request->user(), $data['pin']);
        } catch (RuntimeException $e) {
            $mins = max(1, (int) ceil(((int) $e->getMessage()) / 60));

            return response()->json(['message' => "Too many wrong PINs. Try again in {$mins} minute".($mins === 1 ? '' : 's').'.'], 429);
        }
        if (! $ok) {
            DocumentAccessLog::note($request->user(), 'Wrong PIN', 'vault_failed');

            return response()->json(['message' => 'That PIN is not right.'], 422);
        }

        DocumentAccessLog::note($request->user(), 'Password vault', 'vault_unlocked');

        return response()->json(['next' => $request->session()->pull('vault_next')]);
    }

    public function lock(Request $request): JsonResponse
    {
        VaultService::lock($request);

        return response()->json(null, 204);
    }

    public function store(VaultItemRequest $request): JsonResponse
    {
        $key = $this->unlocked($request);
        $item = new VaultItem;
        $item->forceFill(['user_id' => $request->user()->familyOwnerId(), 'payload' => VaultService::sealItem($key, $request->validated())])->save();
        DocumentAccessLog::note($request->user(), (string) $request->validated('title'), 'vault_added');

        return response()->json($this->present($item, $request->validated()), 201);
    }

    public function update(VaultItemRequest $request, VaultItem $item): JsonResponse
    {
        $key = $this->unlocked($request);
        $this->owns($request, $item);
        $item->forceFill(['payload' => VaultService::sealItem($key, $request->validated())])->save();
        DocumentAccessLog::note($request->user(), (string) $request->validated('title'), 'vault_edited');

        return response()->json($this->present($item, $request->validated()));
    }

    public function destroy(Request $request, VaultItem $item): JsonResponse
    {
        $this->unlocked($request);
        $this->owns($request, $item);
        // The title lives inside the sealed payload; open it once so the trail says what was removed.
        $title = VaultService::openItem($this->unlocked($request), $item)['title'] ?? 'a login';
        DocumentAccessLog::note($request->user(), (string) $title, 'vault_deleted');
        $item->delete();

        return response()->json(null, 204);
    }

    /** Give a parent their own PIN for the vault (also used to reset a forgotten PIN, or to change your own). */
    public function grant(Request $request): JsonResponse
    {
        $key = $this->unlocked($request);
        $data = $request->validate(['user_id' => ['required', 'integer'], 'pin' => ['required', 'string', 'min:6', 'max:100']]);
        $target = $this->parents($request->user())->firstWhere('id', (int) $data['user_id']);
        abort_unless($target, 422, 'That person can\'t be given access.');

        VaultService::grant($request->user()->familyOwnerId(), $target->id, $key, $data['pin']);
        DocumentAccessLog::note($request->user(), $target->name, 'vault_access');

        return response()->json(['ok' => true]);
    }

    public function revoke(Request $request, int $userId): JsonResponse
    {
        $this->unlocked($request);
        $ownerId = $request->user()->familyOwnerId();
        $keys = VaultKey::where('user_id', $ownerId);
        abort_if((clone $keys)->count() <= 1, 422, 'Someone must keep access, or the vault could never be opened again.');
        abort_if($userId === $request->user()->id, 422, 'Use another parent to remove your own access.');

        (clone $keys)->where('member_user_id', $userId)->delete();
        DocumentAccessLog::note($request->user(), (string) (User::find($userId)->name ?? 'someone'), 'vault_removed');

        return response()->json(null, 204);
    }

    /**
     * The saved item as the page shows it, so the browser can put it straight into the list.
     *
     * @param  array<string, mixed>  $d
     * @return array<string, mixed>
     */
    private function present(VaultItem $i, array $d): array
    {
        return [
            'id' => $i->id,
            'title' => (string) ($d['title'] ?? ''),
            'username' => $d['username'] ?? null,
            'password' => $d['password'] ?? null,
            'url' => $d['url'] ?? null,
            'notes' => $d['notes'] ?? null,
            'updated_at' => $i->updated_at?->toIso8601String(),
        ];
    }

    private function unlocked(Request $request): string
    {
        $key = VaultService::key($request);
        abort_if($key === null, 423, 'The vault is locked.');

        return $key;
    }

    private function owns(Request $request, VaultItem $item): void
    {
        abort_unless($item->user_id === $request->user()->familyOwnerId(), 403);
    }

    /** Logins in this family who may use documents/vault features. @return \Illuminate\Support\Collection<int, User> */
    private function parents(User $user): \Illuminate\Support\Collection
    {
        $ownerId = $user->familyOwnerId();
        $ids = FamilyMember::where('user_id', $ownerId)->whereNotNull('linked_user_id')->pluck('linked_user_id')->push($ownerId)->unique();

        return User::whereIn('id', $ids)->orderBy('name')->get()->filter(fn (User $u) => $u->can('documents.view'))->values();
    }
}
