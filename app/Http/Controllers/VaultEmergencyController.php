<?php

namespace App\Http\Controllers;

use App\Models\DocumentAccessLog;
use App\Models\FamilyMember;
use App\Models\User;
use App\Models\VaultEmergency;
use App\Notifications\PushAlert;
use App\Services\VaultService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Emergency access to the password vault, for the day nobody remembers a PIN (or someone can't be asked).
 * The vault key is locked under a long random code kept offline by a trusted parent. Using it takes three things:
 * the code, a request that tells every parent, and a waiting period in which any parent with access can cancel.
 * A database copy or the app key alone still reveals nothing.
 */
class VaultEmergencyController extends Controller
{
    /** A parent with an unlocked vault names the trusted parent and gets the code, once. */
    public function store(Request $request): JsonResponse
    {
        $key = VaultService::key($request);
        abort_if($key === null, 423, 'Unlock the vault first.');
        $data = $request->validate([
            'grantee_user_id' => ['required', 'integer'],
            'wait_days' => ['required', 'integer', 'min:1', 'max:14'],
        ]);

        $user = $request->user();
        $grantee = $this->parents($user)->firstWhere('id', (int) $data['grantee_user_id']);
        abort_if($grantee === null, 422, 'That person can\'t be given emergency access.');
        abort_if($grantee->id === $user->id, 422, 'Choose someone else: you can already open the vault.');

        $code = VaultService::setEmergency($user->familyOwnerId(), $grantee->id, (int) $data['wait_days'], $key);
        DocumentAccessLog::note($user, $grantee->name, 'vault_emergency_set');
        $this->tell($user, 'Vault emergency access set up', "{$user->name} named {$grantee->name} as the emergency contact for the password vault.", $grantee->id);

        return response()->json(['code' => $code], 201);
    }

    public function destroy(Request $request): JsonResponse
    {
        abort_if(VaultService::key($request) === null, 423, 'Unlock the vault first.');
        VaultEmergency::where('user_id', $request->user()->familyOwnerId())->delete();
        DocumentAccessLog::note($request->user(), 'Emergency access turned off', 'vault_emergency_off');

        return response()->json(null, 204);
    }

    /** The trusted parent asks. Everyone is told; nothing opens until the waiting period is over. */
    public function request(Request $request): JsonResponse
    {
        $row = $this->forGrantee($request);
        $this->verified($request, $row);

        if (! $row->available_at) {
            $row->forceFill(['requested_at' => now(), 'available_at' => now()->addDays($row->wait_days)])->save();
            $user = $request->user();
            DocumentAccessLog::note($user, 'Asked for emergency access', 'vault_emergency_requested');
            $this->tell($user, 'Emergency vault access requested', "{$user->name} asked to open the password vault. It becomes available on {$row->available_at?->format('M j')} unless a parent cancels it in Passwords.", null);
        }

        return response()->json(['available_at' => $row->available_at?->toIso8601String()]);
    }

    /** Any parent who still has vault access can stop a request. */
    public function cancel(Request $request): JsonResponse
    {
        $user = $request->user();
        $ownerId = $user->familyOwnerId();
        abort_unless(VaultService::hasKey($user), 403, 'Only a parent with vault access can cancel.');
        $row = VaultEmergency::where('user_id', $ownerId)->whereNotNull('available_at')->first();
        abort_if($row === null, 404);

        $row->forceFill(['requested_at' => null, 'available_at' => null])->save();
        DocumentAccessLog::note($user, 'Cancelled an emergency request', 'vault_emergency_cancelled');
        $this->tell($user, 'Emergency vault request cancelled', "{$user->name} cancelled the emergency request.", null);

        return response()->json(null, 204);
    }

    /** After the wait, the code plus a new PIN gives the trusted parent their own copy. The code is then spent. */
    public function open(Request $request): JsonResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:60'], 'pin' => ['required', 'string', 'min:6', 'max:100']]);
        $row = $this->forGrantee($request);
        abort_unless($row->available_at && $row->available_at->lte(now()), 422, 'The waiting period isn\'t over yet.');
        $key = $this->verified($request, $row);

        $user = $request->user();
        VaultService::grant($user->familyOwnerId(), $user->id, $key, $data['pin']);
        $row->delete();
        DocumentAccessLog::note($user, 'Opened with the emergency code', 'vault_emergency_opened');
        $this->tell($user, 'Vault opened with the emergency code', "{$user->name} now has access to the password vault. Set up a new emergency code in Passwords.", null);

        return response()->json(['ok' => true]);
    }

    private function forGrantee(Request $request): VaultEmergency
    {
        $row = VaultEmergency::where('user_id', $request->user()->familyOwnerId())->where('grantee_user_id', $request->user()->id)->first();
        abort_if($row === null, 403, 'You are not set up for emergency access.');

        return $row;
    }

    /** Checks the code (rate limited like PINs) and returns the vault key. */
    private function verified(Request $request, VaultEmergency $row): string
    {
        $request->validate(['code' => ['required', 'string', 'max:60']]);
        $limiter = 'vault-emergency:'.$request->user()->id;
        if (RateLimiter::tooManyAttempts($limiter, VaultService::MAX_ATTEMPTS)) {
            abort(429, 'Too many wrong codes. Try again later.');
        }
        $key = VaultService::openEmergency($row, (string) $request->input('code'));
        if ($key === null) {
            RateLimiter::hit($limiter, VaultService::LOCKOUT_SECONDS);
            DocumentAccessLog::note($request->user(), 'Wrong emergency code', 'vault_failed');
            abort(422, 'That emergency code is not right.');
        }
        RateLimiter::clear($limiter);

        return $key;
    }

    /** Tells the family's parents (not the actor; optionally not one more person). */
    private function tell(User $actor, string $title, string $body, ?int $exceptId): void
    {
        $this->parents($actor)->reject(fn (User $u) => $u->id === $actor->id || $u->id === $exceptId)
            ->each(fn (User $u) => $u->notify(new PushAlert($title, $body, '/vault', 'vault-emergency')));
    }

    /** @return \Illuminate\Support\Collection<int, User> */
    private function parents(User $user): \Illuminate\Support\Collection
    {
        $ownerId = $user->familyOwnerId();
        $ids = FamilyMember::where('user_id', $ownerId)->whereNotNull('linked_user_id')->pluck('linked_user_id')->push($ownerId)->unique();

        return User::whereIn('id', $ids)->orderBy('name')->get()->filter(fn (User $u) => $u->can('documents.view'))->values();
    }
}
