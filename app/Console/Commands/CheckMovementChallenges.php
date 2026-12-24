<?php

namespace App\Console\Commands;

use App\Models\MovementChallenge;
use App\Models\User;
use App\Services\MovementService;
use Illuminate\Console\Command;

/** Catches challenges met through pet walks or place visits, which are not taps on the movement page. */
class CheckMovementChallenges extends Command
{
    protected $signature = 'movement:check';

    protected $description = 'Announce family movement challenges that have been reached';

    public function handle(MovementService $movement): int
    {
        User::whereIn('id', MovementChallenge::whereNull('completed_at')->distinct()->pluck('user_id'))->get()
            ->each(fn (User $owner) => $movement->check($owner));

        return self::SUCCESS;
    }
}
