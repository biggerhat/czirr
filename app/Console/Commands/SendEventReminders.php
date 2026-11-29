<?php

namespace App\Console\Commands;

use App\Services\EventReminderService;
use Illuminate\Console\Command;

class SendEventReminders extends Command
{
    protected $signature = 'events:remind';

    protected $description = 'Send alerts for calendar events whose reminder time has arrived';

    public function handle(EventReminderService $service): int
    {
        $this->info('Sent '.$service->run().' reminder(s).');

        return self::SUCCESS;
    }
}
