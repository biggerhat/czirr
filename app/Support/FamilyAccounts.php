<?php

namespace App\Support;

use App\Models\FamilyInvite;
use App\Models\FamilyMember;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Which logins a family may attach to its members, and whether a login has been running a family of its own. A login
 * joins a family only by accepting its invite: nobody else on the site can be picked, listed or pulled in.
 */
class FamilyAccounts
{
    /** Tables whose rows under an account's own id are a household's things. */
    private const DATA = [
        'events', 'chores', 'family_lists', 'recipes', 'contacts', 'expenses', 'bills', 'incomes', 'media_items',
        'pets', 'memories', 'places', 'family_documents', 'vault_items', 'vehicles', 'gift_ideas',
    ];

    /**
     * The owner's own login, plus logins that accepted this family's invite and haven't since joined another.
     *
     * @return Collection<int, User>
     */
    public static function linkable(int $ownerId): Collection
    {
        $invited = FamilyInvite::where('user_id', $ownerId)->whereNotNull('accepted_by')->pluck('accepted_by');
        $elsewhere = FamilyMember::whereIn('linked_user_id', $invited)->where('user_id', '!=', $ownerId)
            ->whereColumn('linked_user_id', '!=', 'user_id')->pluck('linked_user_id');

        return User::whereIn('id', $invited->diff($elsewhere)->push($ownerId)->unique())
            ->orderBy('name')->get(['id', 'name', 'email']);
    }

    public static function hasData(int $userId): bool
    {
        foreach (self::DATA as $table) {
            if (DB::table($table)->where('user_id', $userId)->exists()) {
                return true;
            }
        }

        return false;
    }

    /** Nothing but (at most) the entry for themself that opening the Family page makes: safe to move into a family. */
    public static function isEmptyHousehold(User $user): bool
    {
        return ! $user->hasRole('admin')
            && ! $user->familyMembers()->where(fn ($q) => $q->whereNull('linked_user_id')->orWhere('linked_user_id', '!=', $user->id))->exists()
            && ! self::hasData($user->id);
    }
}
