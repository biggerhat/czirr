<?php

use App\Models\FamilyMember;
use App\Models\Ride;
use App\Notifications\PushAlert;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;

beforeEach(fn () => Carbon::setTestNow('2026-06-10 19:00:00')); // Wed 14:00 Chicago
afterEach(fn () => Carbon::setTestNow());

function rideSetup(): array
{
    $owner = createAdminUser();
    $owner->forceFill(['timezone' => 'America/Chicago'])->save();
    $me = FamilyMember::where('linked_user_id', $owner->id)->first();
    $kid = FamilyMember::factory()->create(['user_id' => $owner->id, 'name' => 'Sam', 'nickname' => null]);

    return [$owner, $me, $kid];
}

function newRide($owner, array $over = []): Ride
{
    return $owner->rides()->create([
        'title' => 'Soccer', 'kind' => 'pickup', 'day_of_week' => 3, 'time' => '14:30',
        'starts_on' => '2026-06-01', ...$over,
    ]);
}

test('rides are created, validated and kept inside the family', function () {
    [$owner, $me, $kid] = rideSetup();
    $other = createAdminUser();
    $theirs = FamilyMember::factory()->create(['user_id' => $other->id]);
    $body = ['title' => 'Piano', 'kind' => 'dropoff', 'day_of_week' => 2, 'time' => '16:00', 'rider_member_id' => $kid->id, 'driver_member_id' => $me->id, 'starts_on' => '2026-06-01'];

    $this->actingAs($owner)->postJson('/rides', $body)->assertCreated();
    $this->actingAs($owner)->postJson('/rides', [...$body, 'kind' => 'teleport'])->assertUnprocessable();
    $this->actingAs($owner)->postJson('/rides', [...$body, 'time' => '4pm'])->assertUnprocessable();
    $this->actingAs($owner)->postJson('/rides', [...$body, 'driver_member_id' => $theirs->id])->assertUnprocessable();

    $ride = Ride::first();
    $this->actingAs($other)->putJson("/rides/{$ride->id}", $body)->assertForbidden();
    $this->actingAs($other)->deleteJson("/rides/{$ride->id}")->assertForbidden();
    $this->actingAs($other)->putJson("/rides/{$ride->id}/driver", ['date' => '2026-06-16', 'driver_member_id' => $theirs->id])->assertForbidden();
});

test('the schedule shows each weekly occurrence and per-date swaps beat the default driver', function () {
    [$owner, $me, $kid] = rideSetup();
    $ride = newRide($owner, ['driver_member_id' => $me->id, 'rider_member_id' => $kid->id]);

    $this->actingAs($owner)->putJson("/rides/{$ride->id}/driver", ['date' => '2026-06-17', 'driver_member_id' => $kid->id])->assertOk();

    $page = $this->actingAs($owner)->get('/rides')->viewData('page')['props'];
    $up = collect($page['upcoming']);
    expect($up->pluck('date')->all())->toBe(['2026-06-10', '2026-06-17'])
        ->and($up[0]['driver'])->toBe($me->display_name)->and($up[0]['overridden'])->toBeFalse()
        ->and($up[1]['driver'])->toBe('Sam')->and($up[1]['overridden'])->toBeTrue();

    $this->actingAs($owner)->putJson("/rides/{$ride->id}/driver", ['date' => '2026-06-17', 'driver_member_id' => null, 'reset' => true])->assertOk();
    $up = collect($this->actingAs($owner)->get('/rides')->viewData('page')['props']['upcoming']);
    expect($up[1]['driver'])->toBe($me->display_name);
});

test('a swap must land on a day the ride actually runs', function () {
    [$owner, $me] = rideSetup();
    $ride = newRide($owner);
    $this->actingAs($owner)->putJson("/rides/{$ride->id}/driver", ['date' => '2026-06-11', 'driver_member_id' => $me->id])->assertUnprocessable();
});

test('ride end dates are honoured', function () {
    [$owner] = rideSetup();
    newRide($owner, ['ends_on' => '2026-06-12']);
    $dates = collect($this->actingAs($owner)->get('/rides')->viewData('page')['props']['upcoming'])->pluck('date')->all();
    expect($dates)->toBe(['2026-06-10']);
});

test('non-parents can take a ride for themselves or hand it back, nothing more', function () {
    $kidUser = createUserWithRole('child');
    $kidUser->forceFill(['timezone' => 'America/Chicago'])->save();
    $mine = FamilyMember::where('linked_user_id', $kidUser->id)->first();
    $owner = \App\Models\User::find($mine->user_id);
    $sibling = FamilyMember::factory()->create(['user_id' => $owner->id]);
    $ride = newRide($owner);

    $this->actingAs($kidUser)->putJson("/rides/{$ride->id}/driver", ['date' => '2026-06-17', 'driver_member_id' => $mine->id])->assertOk();
    $this->actingAs($kidUser)->putJson("/rides/{$ride->id}/driver", ['date' => '2026-06-17', 'driver_member_id' => $sibling->id])->assertForbidden();
    $this->actingAs($kidUser)->putJson("/rides/{$ride->id}/driver", ['date' => '2026-06-17', 'driver_member_id' => null])->assertOk(); // hand back
    $this->actingAs($kidUser)->putJson("/rides/{$ride->id}/driver", ['date' => '2026-06-24', 'driver_member_id' => null])->assertForbidden(); // wasn't theirs
    $this->actingAs($kidUser)->postJson('/rides', [])->assertForbidden();
});

test('the driver is reminded about half an hour before; nobody-driving alerts the parents', function () {
    Notification::fake();
    [$owner, $me, $kid] = rideSetup();
    newRide($owner, ['driver_member_id' => $me->id, 'title' => 'Soccer']);
    newRide($owner, ['driver_member_id' => null, 'title' => 'Piano', 'time' => '14:25']);

    Carbon::setTestNow('2026-06-10 19:05:00'); // 14:05 local → both 25 min away
    $this->artisan('rides:remind')->assertSuccessful();

    Notification::assertSentTo($owner, PushAlert::class, fn ($n) => $n->title === 'Soccer');
    Notification::assertSentTo($owner, PushAlert::class, fn ($n) => $n->title === 'Nobody is driving: Piano');

    $this->artisan('rides:remind');
    Notification::assertSentToTimes($owner, PushAlert::class, 2); // once each
});

test('too early or too late means no reminder', function () {
    Notification::fake();
    [$owner, $me] = rideSetup();
    newRide($owner, ['driver_member_id' => $me->id]);

    Carbon::setTestNow('2026-06-10 18:00:00'); // 13:00 local, 90 min away
    $this->artisan('rides:remind');
    Carbon::setTestNow('2026-06-10 19:40:00'); // 14:40, already started
    $this->artisan('rides:remind');
    Notification::assertNothingSent();
});

test('the driving tally counts the last 8 weeks, honours swaps, and includes parents who have not driven', function () {
    [$owner, $me, $kid] = rideSetup();
    $other = FamilyMember::factory()->create(['user_id' => $owner->id, 'name' => 'Pat', 'role' => App\Enums\FamilyRole::Parent, 'nickname' => null]);
    $ride = newRide($owner, ['driver_member_id' => $me->id, 'starts_on' => '2026-01-01']); // Wednesdays

    $tally = fn () => collect($this->actingAs($owner)->get('/rides')->viewData('page')['props']['tally'])->pluck('drives', 'name');

    // Wednesdays in the 56 days before Wed 2026-06-10 (today excluded): Apr 15 … Jun 3 = 8 drives.
    expect($tally()[$me->display_name])->toBe(8)->and($tally()['Pat'])->toBe(0)->and($tally())->not->toHaveKey('Sam');

    // Pat took over one of those Wednesdays.
    $ride->overrides()->create(['date' => '2026-05-27', 'driver_member_id' => $other->id]);
    expect($tally()[$me->display_name])->toBe(7)->and($tally()['Pat'])->toBe(1);

    // A future swap and today's ride are not counted yet.
    $ride->overrides()->create(['date' => '2026-06-17', 'driver_member_id' => $other->id]);
    expect($tally()['Pat'])->toBe(1);
});
