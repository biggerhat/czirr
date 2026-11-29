<?php

use App\Models\MaintenanceTask;
use App\Notifications\PushAlert;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;

beforeEach(fn () => Carbon::setTestNow('2026-06-10 15:00:00'));
afterEach(fn () => Carbon::setTestNow());

function task($owner, array $attrs = []): MaintenanceTask
{
    return $owner->maintenanceTasks()->create([
        'name' => 'Furnace filter', 'category' => 'home', 'interval_count' => 3, 'interval_unit' => 'months',
        'next_due_on' => '2026-06-20', ...$attrs,
    ]);
}

test('tasks can be created, validated and scoped to the family', function () {
    $owner = createAdminUser();
    $other = createAdminUser();
    $body = ['name' => 'Oil change', 'category' => 'car', 'interval_count' => 6, 'interval_unit' => 'months', 'next_due_on' => '2026-07-01'];

    $this->actingAs($owner)->postJson('/maintenance', $body)->assertCreated();
    $this->actingAs($owner)->postJson('/maintenance', [...$body, 'interval_unit' => 'decades'])->assertUnprocessable();
    $this->actingAs($owner)->postJson('/maintenance', [...$body, 'interval_count' => 0])->assertUnprocessable();

    $t = MaintenanceTask::first();
    expect($t->user_id)->toBe($owner->id);
    $this->actingAs($other)->putJson("/maintenance/{$t->id}", $body)->assertForbidden();
    $this->actingAs($other)->postJson("/maintenance/{$t->id}/done")->assertForbidden();
    $this->actingAs($other)->deleteJson("/maintenance/{$t->id}")->assertForbidden();
});

test('doing it moves the next due date out from the day it was done', function () {
    $owner = createAdminUser();
    $t = task($owner, ['next_due_on' => '2026-06-01']);

    $this->actingAs($owner)->postJson("/maintenance/{$t->id}/done", ['note' => 'Bought 2'])
        ->assertOk()->assertJson(['next_due_on' => '2026-09-10']);

    $t->refresh();
    expect($t->last_done_on->toDateString())->toBe('2026-06-10')
        ->and($t->logs)->toHaveCount(1)->and($t->logs->first()->note)->toBe('Bought 2')->and($t->logs->first()->done_by)->toBe($owner->id);

    // Back-dating an older completion records it but doesn't drag the schedule backwards.
    $this->actingAs($owner)->postJson("/maintenance/{$t->id}/done", ['done_on' => '2026-05-01'])->assertOk();
    expect($t->fresh()->next_due_on->toDateString())->toBe('2026-09-10')->and($t->logs()->count())->toBe(2);

    $this->actingAs($owner)->postJson("/maintenance/{$t->id}/done", ['done_on' => '2026-06-20'])->assertUnprocessable(); // future
});

test('month arithmetic does not overflow', function () {
    $t = new MaintenanceTask(['interval_count' => 1, 'interval_unit' => 'months']);
    expect($t->dueAfter(Carbon::parse('2026-01-31'))->toDateString())->toBe('2026-02-28');
    $t->interval_unit = 'years';
    expect($t->dueAfter(Carbon::parse('2024-02-29'))->toDateString())->toBe('2025-02-28');
});

test('the page lists overdue, soon and later', function () {
    $owner = createAdminUser();
    task($owner, ['name' => 'A', 'next_due_on' => '2026-06-01']);
    task($owner, ['name' => 'B', 'next_due_on' => '2026-06-15']);
    task($owner, ['name' => 'C', 'next_due_on' => '2026-12-01']);

    $this->actingAs($owner)->get('/maintenance')->assertInertia(fn ($p) => $p
        ->component('maintenance/Index')
        ->where('tasks.0.status', 'overdue')->where('tasks.0.days_until', -9)
        ->where('tasks.1.status', 'soon')->where('tasks.2.status', 'later')
        ->where('can.edit', true));
});

test('kids can see it but not change it', function () {
    $kid = createUserWithRole('child');
    $this->actingAs($kid)->get('/maintenance')->assertOk();
    $this->actingAs($kid)->postJson('/maintenance', [])->assertForbidden();
});

test('reminders go out a week ahead, on the day, and weekly when overdue — once each', function () {
    Notification::fake();
    $owner = createAdminUser();
    $owner->forceFill(['timezone' => 'UTC'])->save();
    Carbon::setTestNow('2026-06-10 09:05:00');

    task($owner, ['name' => 'Week', 'next_due_on' => '2026-06-17']);
    task($owner, ['name' => 'Today', 'next_due_on' => '2026-06-10']);
    task($owner, ['name' => 'Late', 'next_due_on' => '2026-06-03']);
    task($owner, ['name' => 'Quiet', 'next_due_on' => '2026-06-12']);

    $this->artisan('maintenance:remind')->assertSuccessful();
    Notification::assertSentToTimes($owner, PushAlert::class, 3);
    Notification::assertSentTo($owner, PushAlert::class, fn ($n) => $n->title === 'Late' && $n->body === 'Overdue by 7 days');

    $this->artisan('maintenance:remind')->assertSuccessful(); // no duplicates
    Notification::assertSentToTimes($owner, PushAlert::class, 3);
});
