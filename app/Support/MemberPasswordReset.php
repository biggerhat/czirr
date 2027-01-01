<?php

namespace App\Support;

use App\Models\FamilyInvite;
use App\Models\FamilyMember;
use App\Models\User;
use App\Notifications\PushAlert;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * A family admin setting a new password for someone in their family who has lost theirs. Whoever sets a password can
 * sign in as that person, so this is narrower than "is linked to us": linking an existing login to a family member
 * needs no consent from that login, so an account with a family's worth of its own data is never resettable unless it
 * joined through this family's invite.
 */
class MemberPasswordReset
{
    /** Tables whose rows under an account's own id mean it has been running a family of its own. */
    private const OWN_DATA = ['family_members', 'events', 'chores', 'family_lists', 'recipes', 'contacts', 'expenses', 'media_items'];

    /** Only a family admin (`roles.manage`) or the family owner may reset anybody's password. */
    public static function allowed(User $actor): bool
    {
        return $actor->familyOwnerId() === $actor->id || $actor->can('roles.manage');
    }

    /** Why this member's password can't be reset by this person, or null when it can. */
    public static function blocker(User $actor, FamilyMember $member): ?string
    {
        $ownerId = $actor->familyOwnerId();
        if (! self::allowed($actor) || $member->user_id !== $ownerId) {
            return 'Only a family admin can reset passwords.';
        }

        $target = $member->linked_user_id ? User::find($member->linked_user_id) : null;
        if (! $target) {
            return 'This person has no login to reset.';
        }
        if ($target->id === $actor->id) {
            return 'Change your own password under Settings.';
        }
        if ($target->id === $ownerId) {
            return "The family owner's password can't be reset by someone else. They can use “Forgot password”.";
        }
        if ($target->hasRole('admin') && ! $actor->can('roles.manage')) {
            return "Only an admin can reset an admin's password.";
        }

        $elsewhere = FamilyMember::where('linked_user_id', $target->id)->whereNotIn('user_id', [$ownerId, $target->id])->exists();
        $invited = FamilyInvite::where('user_id', $ownerId)->where('accepted_by', $target->id)->exists();
        if ($elsewhere || (! $invited && self::hasOwnData($target->id))) {
            return 'This login has its own family data, so only its owner can reset it, with “Forgot password”.';
        }

        return null;
    }

    public static function reset(User $actor, FamilyMember $member, string $password): void
    {
        /** @var User $target */
        $target = User::findOrFail($member->linked_user_id);
        $target->forceFill(['password' => $password, 'remember_token' => Str::random(60)])->save();

        // Sign them out wherever they are, and drop any emailed reset link still waiting.
        DB::table(config('session.table', 'sessions'))->where('user_id', $target->id)->delete();
        DB::table(config('auth.passwords.users.table', 'password_reset_tokens'))->where('email', $target->email)->delete();

        // Never silent: the person finds this in their notifications.
        $target->notify(new PushAlert('Your password was changed', "{$actor->name} set a new password for your account.", '/settings/password', 'password-reset'));
        Log::info('Family password reset', ['by' => $actor->id, 'for' => $target->id]);
    }

    private static function hasOwnData(int $userId): bool
    {
        foreach (self::OWN_DATA as $table) {
            if (DB::table($table)->where('user_id', $userId)->exists()) {
                return true;
            }
        }

        return false;
    }
}
