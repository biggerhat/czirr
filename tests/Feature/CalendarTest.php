<?php

use App\Models\BudgetCategory;
use App\Models\Event;
use App\Models\User;

test('guests are redirected to the login page', function () {
    $this->get(route('calendar.index'))->assertRedirect(route('login'));
});

test('authenticated user can view calendar', function () {
    $user = createAdminUser();

    $this->actingAs($user)
        ->get(route('calendar.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('calendar/Index'));
});

test('calendar seeds default budget categories for new user', function () {
    $user = createAdminUser();

    expect(BudgetCategory::where('user_id', $user->id)->count())->toBe(0);

    $this->actingAs($user)->get(route('calendar.index'));

    expect(BudgetCategory::where('user_id', $user->id)->count())->toBeGreaterThan(0);
});

test('a one-off event can be dragged to another day keeping its time; repeating and other families stay put', function () {
    $user = createAdminUser();
    $user->update(['timezone' => 'America/New_York']);
    $event = Event::factory()->create([
        'user_id' => $user->id,
        'starts_at' => '2026-12-10 23:30:00', // 6:30pm New York
        'ends_at' => '2026-12-11 00:30:00',
        'is_all_day' => false,
    ]);

    $this->actingAs($user)->patchJson("/events/{$event->id}/move", ['date' => '2026-12-15', 'timezone' => 'America/New_York'])->assertOk();
    $event->refresh();
    expect($event->starts_at->toDateTimeString())->toBe('2026-12-15 23:30:00')
        ->and($event->ends_at->toDateTimeString())->toBe('2026-12-16 00:30:00');

    $repeating = Event::factory()->create(['user_id' => $user->id, 'rrule' => 'FREQ=WEEKLY']);
    $this->actingAs($user)->patchJson("/events/{$repeating->id}/move", ['date' => '2026-12-20'])->assertUnprocessable();

    $other = createAdminUser();
    $this->actingAs($other)->patchJson("/events/{$event->id}/move", ['date' => '2026-12-20'])->assertForbidden();

    $kid = User::factory()->create();
    $kid->assignRole('child');
    \App\Models\FamilyMember::factory()->create(['user_id' => $user->id, 'name' => 'Kid', 'linked_user_id' => $kid->id]);
    $this->actingAs($kid)->patchJson("/events/{$event->id}/move", ['date' => '2026-12-20'])->assertForbidden();
});
