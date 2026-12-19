<?php

namespace App\Console\Commands;

use App\Models\Allowance;
use App\Models\ChoreCompletion;
use App\Models\User;
use App\Notifications\PushAlert;
use App\Services\SavingsService;
use Illuminate\Console\Command;

/**
 * On each person's pay day (from 7 am, in the family owner's timezone) deposit
 * weekly_amount + per_point × approved chore points from the last 7 days into their savings.
 */
class PayAllowances extends Command
{
    protected $signature = 'allowance:pay';

    protected $description = 'Deposit weekly allowances into savings accounts';

    public function handle(SavingsService $savings): int
    {
        $paid = 0;

        Allowance::where('is_active', true)->with('familyMember.linkedUser')->get()->each(function (Allowance $a) use ($savings, &$paid) {
            $member = $a->familyMember;
            $owner = User::find($a->user_id);
            if (! $owner) {
                return;
            }

            $now = $owner->localNow();
            $today = $now->copy()->startOfDay();
            if ($now->hour < 7 || $today->dayOfWeek !== $a->pay_day || $a->last_paid_on?->toDateString() === $today->toDateString()) {
                return;
            }

            // Approved points only (the model's global scope hides pending ones).
            $points = (int) ChoreCompletion::where('family_member_id', $member->id)
                ->whereCalendarDay('completed_date', '>=', $today->copy()->subDays(7)->toDateString())
                ->whereCalendarDay('completed_date', '<', $today->toDateString())
                ->sum('points_earned');

            $amount = round((float) $a->weekly_amount + (float) $a->per_point * $points, 2);

            $a->forceFill(['last_paid_on' => $today])->save();
            if ($amount <= 0) {
                return;
            }

            $note = (float) $a->per_point > 0
                ? sprintf('Weekly allowance ($%s + %d pts)', number_format((float) $a->weekly_amount, 2), $points)
                : 'Weekly allowance';
            $owner->savingsEntries()->create([
                'family_member_id' => $member->id, 'amount' => $amount, 'note' => $note, 'entry_date' => $today->toDateString(),
            ]);

            $member->linkedUser?->notify(new PushAlert('Allowance day! 💰', '$'.number_format($amount, 2).' was added to your savings.', '/savings', 'allowance'));
            $savings->checkGoals($member);
            $paid++;
        });

        $this->info("Paid {$paid} allowance(s).");

        return self::SUCCESS;
    }
}
