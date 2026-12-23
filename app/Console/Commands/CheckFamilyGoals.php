<?php

namespace App\Console\Commands;

use App\Models\FamilyGoal;
use App\Services\FamilyGoalService;
use Illuminate\Console\Command;

/** Catches goals met through approvals or edits that did not go through a tick. */
class CheckFamilyGoals extends Command
{
    protected $signature = 'goals:check';

    protected $description = 'Announce family goals that have been reached';

    public function handle(FamilyGoalService $goals): int
    {
        FamilyGoal::whereNull('completed_at')->distinct()->pluck('user_id')->each(fn ($id) => $goals->check((int) $id));

        return self::SUCCESS;
    }
}
