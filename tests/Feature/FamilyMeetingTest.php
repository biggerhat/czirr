<?php

use App\Models\FamilyMeeting;
use App\Models\FamilyMember;
use Carbon\Carbon;

test('the meeting page shows the week with events and dinners', function () {
    Carbon::setTestNow('2027-03-03 12:00:00'); // a Wednesday
    $owner = createAdminUser();
    $owner->forceFill(['timezone' => 'UTC'])->save();
    $owner->events()->create(['title' => 'Soccer', 'starts_at' => '2027-03-04 22:00:00', 'ends_at' => '2027-03-04 23:00:00', 'is_all_day' => false]);
    $owner->mealPlanEntries()->create(['date' => '2027-03-05', 'meal_type' => 'dinner', 'name' => 'Tacos']);

    $this->actingAs($owner)->get('/meeting')->assertInertia(fn ($p) => $p
        ->component('meeting/Index')
        ->where('week_of', '2027-03-01')
        ->has('days', 7)
        ->where('days.3.events.0.title', 'Soccer')
        ->where('days.4.meals.0.name', 'Tacos')
        ->where('can.edit', true));
    Carbon::setTestNow();
});

test('from Friday the page opens on the coming week, and ?week= overrides', function () {
    Carbon::setTestNow('2027-03-05 12:00:00'); // Friday
    $owner = createAdminUser();
    $owner->forceFill(['timezone' => 'UTC'])->save();

    $this->actingAs($owner)->get('/meeting')->assertInertia(fn ($p) => $p->where('week_of', '2027-03-08'));
    $this->actingAs($owner)->get('/meeting?week=2027-03-03')->assertInertia(fn ($p) => $p->where('week_of', '2027-03-01'));
    $this->actingAs($owner)->get('/meeting?week=nonsense')->assertSessionHasErrors('week');
    Carbon::setTestNow();
});

test('notes are saved per week, per family, and by editors only', function () {
    $owner = createAdminUser();
    $other = createAdminUser();

    $this->actingAs($owner)->putJson('/meeting', ['week_of' => '2027-03-03', 'notes' => 'Camping in April'])->assertOk();
    $this->actingAs($owner)->putJson('/meeting', ['week_of' => '2027-03-01', 'notes' => 'Camping in May'])->assertOk();

    expect(FamilyMeeting::where('user_id', $owner->id)->count())->toBe(1)
        ->and(FamilyMeeting::first()->notes)->toBe('Camping in May')
        ->and(FamilyMeeting::first()->week_of->toDateString())->toBe('2027-03-01');

    $this->actingAs($owner)->get('/meeting?week=2027-03-01')->assertInertia(fn ($p) => $p->where('notes', 'Camping in May'));
    $this->actingAs($other)->get('/meeting?week=2027-03-01')->assertInertia(fn ($p) => $p->where('notes', ''));

    $kid = createUserWithRole('child');
    $this->actingAs($kid)->putJson('/meeting', ['week_of' => '2027-03-01', 'notes' => 'x'])->assertForbidden();
    $this->actingAs($owner)->putJson('/meeting', ['week_of' => '2027-03-01', 'notes' => str_repeat('a', 10001)])->assertUnprocessable();
});

test('birthdays in the week are listed', function () {
    Carbon::setTestNow('2027-03-03 12:00:00');
    $owner = createAdminUser();
    $owner->forceFill(['timezone' => 'UTC'])->save();
    FamilyMember::factory()->create(['user_id' => $owner->id, 'name' => 'Sammy', 'nickname' => null, 'birthdate' => '2015-03-06']);

    $this->actingAs($owner)->get('/meeting?week=2027-03-01')->assertInertia(fn ($p) => $p->where('birthdays.0.name', 'Sammy'));
    Carbon::setTestNow();
});
