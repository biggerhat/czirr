<?php

use App\Models\Chore;
use App\Models\ChoreAssignment;
use App\Models\Event;
use App\Models\FamilyMember;
use App\Models\MealPlanEntry;
use Illuminate\Support\Carbon;

beforeEach(fn () => Carbon::setTestNow('2026-06-10 15:00:00'));
afterEach(fn () => Carbon::setTestNow());

test('the wall display shows today for the whole family', function () {
    $owner = createAdminUser();
    $owner->forceFill(['timezone' => 'UTC'])->save();
    $kid = FamilyMember::factory()->create(['user_id' => $owner->id, 'name' => 'Sam', 'nickname' => null, 'birthdate' => '2016-06-12']);

    Event::factory()->create(['user_id' => $owner->id, 'title' => 'Soccer', 'is_all_day' => false, 'rrule' => null,
        'starts_at' => '2026-06-10 22:00:00', 'ends_at' => '2026-06-10 23:00:00']);
    MealPlanEntry::factory()->create(['user_id' => $owner->id, 'date' => '2026-06-10', 'meal_type' => 'dinner', 'name' => 'Tacos']);
    $chore = Chore::factory()->create(['user_id' => $owner->id, 'name' => 'Dishes', 'is_active' => true]);
    ChoreAssignment::factory()->create(['chore_id' => $chore->id, 'family_member_id' => $kid->id, 'day_of_week' => 3]); // Wednesday

    $this->actingAs($owner)->get('/display')->assertInertia(fn ($p) => $p
        ->component('display/Index')
        ->where('events.0.title', 'Soccer')
        ->where('meals.0.name', 'Tacos')
        ->where('chores.0.name', 'Sam')
        ->where('chores.0.items.0', ['name' => 'Dishes', 'done' => false])
        ->where('birthdays.0.name', 'Sam')
        ->where('birthdays.0.age', 10));
});

test('sections the viewer may not see stay empty', function () {
    $kid = createUserWithRole('child');
    $this->actingAs($kid)->get('/display')->assertOk()->assertInertia(fn ($p) => $p->has('events')->has('photos', 0));
});

test('guests are sent to log in', function () {
    $this->get('/display')->assertRedirect('/login');
});

test('the wall display shows the latest poll with its tallies, and polls are not used as the board note', function () {
    $owner = createAdminUser();
    $this->actingAs($owner)->postJson('/board', ['body' => 'Remember the dentist', 'is_pinned' => false]);
    $this->actingAs($owner)->postJson('/board', ['body' => 'Dinner?', 'poll_options' => ['Pizza', 'Tacos']]);
    $poll = \App\Models\BoardPost::whereNotNull('poll_options')->first();
    $this->actingAs($owner)->postJson("/board/{$poll->id}/vote", ['option' => 1]);

    $this->actingAs($owner)->get('/display')->assertInertia(fn ($p) => $p
        ->where('post.body', 'Remember the dentist')
        ->where('poll.question', 'Dinner?')->where('poll.total', 1)->where('poll.options.1.votes', 1));
});

test('the wall display lists today\'s rides and who is driving', function () {
    $owner = createAdminUser();
    $owner->forceFill(['timezone' => 'UTC'])->save();
    $me = FamilyMember::where('linked_user_id', $owner->id)->first();
    $owner->rides()->create(['title' => 'Soccer', 'kind' => 'pickup', 'day_of_week' => 3, 'time' => '15:30', 'driver_member_id' => $me->id, 'starts_on' => '2026-06-01']);
    $owner->rides()->create(['title' => 'Piano', 'kind' => 'dropoff', 'day_of_week' => 3, 'time' => '17:00', 'starts_on' => '2026-06-01']);

    $this->actingAs($owner)->get('/display')->assertInertia(fn ($p) => $p
        ->where('rides.0.title', 'Soccer')->where('rides.0.driver', $me->display_name)->where('rides.1.driver', null));
});
