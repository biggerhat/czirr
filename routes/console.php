<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('digest:send')->hourly()->withoutOverlapping();
Schedule::command('recap:send')->hourly()->withoutOverlapping();
Schedule::command('events:remind')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('maintenance:remind')->hourly()->withoutOverlapping();
Schedule::command('lists:remind')->hourly()->withoutOverlapping();
Schedule::command('chores:rotate')->hourly()->withoutOverlapping();
Schedule::command('gallery:prune-pending')->daily();

Schedule::call(fn () => \Illuminate\Notifications\DatabaseNotification::where('created_at', '<', now()->subDays(60))->delete())
    ->name('notifications:prune')->daily();
