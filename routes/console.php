<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Heartbeat so the admin health page can tell whether cron is actually running.
Schedule::call(fn () => \Illuminate\Support\Facades\Cache::put('scheduler:heartbeat', now()->timestamp, 3600))->everyMinute()->name('scheduler-heartbeat');
Schedule::command('db:backup')->dailyAt('03:15')->withoutOverlapping();
Schedule::command('digest:send')->hourly()->withoutOverlapping();
Schedule::command('recap:send')->hourly()->withoutOverlapping();
Schedule::command('events:remind')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('maintenance:remind')->hourly()->withoutOverlapping();
Schedule::command('lists:remind')->hourly()->withoutOverlapping();
Schedule::command('documents:remind')->hourly()->withoutOverlapping();
Schedule::command('school:remind')->hourly()->withoutOverlapping();
Schedule::command('vehicles:remind')->hourly()->withoutOverlapping();
Schedule::command('vehicles:recalls')->hourly()->withoutOverlapping();
Schedule::command('weather:alerts')->everyFifteenMinutes()->withoutOverlapping();
Schedule::command('medications:recalls')->hourly()->withoutOverlapping();
Schedule::command('documents:secure')->dailyAt('03:40')->withoutOverlapping();
Schedule::command('health:remind')->hourly()->withoutOverlapping();
Schedule::command('medications:remind')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('pets:remind')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('goals:check')->everyTenMinutes()->withoutOverlapping();
Schedule::command('health:summary')->hourly()->withoutOverlapping();
Schedule::command('movement:check')->everyThirtyMinutes()->withoutOverlapping();
Schedule::command('allowance:pay')->hourly()->withoutOverlapping();
Schedule::command('rides:remind')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('chores:rotate')->hourly()->withoutOverlapping();
Schedule::command('calendars:sync')->hourly()->withoutOverlapping();
Schedule::command('google:sync')->everyFifteenMinutes()->withoutOverlapping();
Schedule::command('gallery:prune-pending')->daily();

Schedule::call(fn () => \Illuminate\Notifications\DatabaseNotification::where('created_at', '<', now()->subDays(60))->delete())
    ->name('notifications:prune')->daily();
