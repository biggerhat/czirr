<?php

use App\Notifications\PushAlert;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;

test('admins get a Monday 8am summary once, and nobody else does', function () {
    Notification::fake();
    $admin = createAdminUser();
    $admin->forceFill(['timezone' => 'America/New_York'])->save();
    $parent = createUserWithRole('parent');
    Cache::put('scheduler:heartbeat', now()->timestamp, 3600);

    // Monday 8:00 in New York = 13:00 UTC (winter).
    $this->travelTo(Carbon\Carbon::parse('2027-03-08 13:00:00', 'UTC')->subHours(1)); // 12:00 UTC = 7:00 NY: too early
    $this->artisan('health:summary')->assertSuccessful();
    Notification::assertNothingSent();

    $this->travelTo(Carbon\Carbon::parse('2027-03-08 13:00:00', 'UTC'));
    $this->artisan('health:summary')->assertSuccessful();
    $this->artisan('health:summary')->assertSuccessful(); // same morning: not twice
    Notification::assertSentToTimes($admin, PushAlert::class, 1);
    Notification::assertNotSentTo($parent, PushAlert::class);
});

test('a stopped scheduler is named in the summary', function () {
    Notification::fake();
    $admin = createAdminUser();
    Cache::forget('scheduler:heartbeat');

    $this->artisan('health:summary --force')->assertSuccessful();
    Notification::assertSentTo($admin, PushAlert::class, fn (PushAlert $n) => str_contains($n->body, 'Scheduler') && str_contains($n->title, 'need'));
});
