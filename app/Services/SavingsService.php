<?php

namespace App\Services;

use App\Models\FamilyMember;
use App\Models\SavingsEntry;
use App\Models\SavingsGoal;
use App\Notifications\PushAlert;

class SavingsService
{
    public function balance(int $memberId): float
    {
        return round((float) SavingsEntry::where('family_member_id', $memberId)->sum('amount'), 2);
    }

    /**
     * Mark (and celebrate) any goals the balance now covers; re-arm ones it no longer covers
     * (e.g. after a payout) so reaching them again counts.
     */
    public function checkGoals(FamilyMember $member): void
    {
        $balance = $this->balance($member->id);

        foreach (SavingsGoal::where('family_member_id', $member->id)->get() as $goal) {
            $covered = $balance >= (float) $goal->target;

            if ($covered && ! $goal->reached_at) {
                $goal->forceFill(['reached_at' => now()])->save();
                $member->linkedUser?->notify(new PushAlert('Goal reached! 🎉', "You've saved enough for {$goal->name}.", '/savings', 'goal'));
                app(FamilyAlerts::class)->notifyManagers($member->user_id, $member->linked_user_id, new PushAlert(
                    'Savings goal reached', "{$member->display_name} has saved enough for {$goal->name}.", '/savings', 'goal',
                ));
            } elseif (! $covered && $goal->reached_at) {
                $goal->forceFill(['reached_at' => null])->save();
            }
        }
    }
}
