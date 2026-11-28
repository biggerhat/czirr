<?php

namespace App\Console\Commands;

use App\Services\ChoreRotationService;
use Illuminate\Console\Command;

class RotateChores extends Command
{
    protected $signature = 'chores:rotate';

    protected $description = 'Rotate weekly-rotating chores to the next family member (once per local week)';

    public function handle(ChoreRotationService $service): int
    {
        $this->info('Rotated '.$service->rotateDue().' chore(s).');

        return self::SUCCESS;
    }
}
