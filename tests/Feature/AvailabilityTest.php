<?php

use App\Models\FamilyMember;
use Carbon\Carbon;

function busyEvent($owner, array $members, string $title, string $start, string $end, array $extra = [])
{
    $e = $owner->events()->create(['title' => $title, 'starts_at' => $start, 'ends_at' => $end, 'is_all_day' => false, ...$extra]);
    $e->familyMembers()->sync($members);

    return $e;
}

test('an overlapping event for a tagged person is reported, others are not', function () {
    $owner = createAdminUser();
    $alex = FamilyMember::factory()->create(['user_id' => $owner->id, 'name' => 'Alex', 'nickname' => null]);
    $jane = FamilyMember::factory()->create(['user_id' => $owner->id, 'name' => 'Jane']);
    busyEvent($owner, [$alex->id], 'Soccer', '2027-03-02 16:00:00', '2027-03-02 17:00:00');
    busyEvent($owner, [$jane->id], 'Piano', '2027-03-02 16:00:00', '2027-03-02 17:00:00');
    busyEvent($owner, [$alex->id], 'Later', '2027-03-02 18:00:00', '2027-03-02 19:00:00');

    $res = $this->actingAs($owner)->getJson('/events/conflicts?'.http_build_query([
        'start' => '2027-03-02T16:30:00Z', 'end' => '2027-03-02T17:30:00Z', 'member_ids' => [$alex->id], 'timezone' => 'UTC',
    ]))->assertOk();

    expect($res->json('conflicts'))->toHaveCount(1)
        ->and($res->json('conflicts.0.title'))->toBe('Soccer')
        ->and($res->json('conflicts.0.people'))->toBe(['Alex']);
});

test('touching events, all-day items and the event being edited do not conflict', function () {
    $owner = createAdminUser();
    $alex = FamilyMember::factory()->create(['user_id' => $owner->id]);
    busyEvent($owner, [$alex->id], 'Ends at 4', '2027-03-02 15:00:00', '2027-03-02 16:00:00');
    busyEvent($owner, [$alex->id], 'Holiday', '2027-03-02 00:00:00', '2027-03-02 23:59:59', ['is_all_day' => true]);
    $self = busyEvent($owner, [$alex->id], 'Me', '2027-03-02 16:00:00', '2027-03-02 17:00:00');

    $q = ['start' => '2027-03-02T16:00:00Z', 'end' => '2027-03-02T17:00:00Z', 'member_ids' => [$alex->id]];
    expect($this->actingAs($owner)->getJson('/events/conflicts?'.http_build_query($q))->json('conflicts'))->toHaveCount(1);
    expect($this->actingAs($owner)->getJson('/events/conflicts?'.http_build_query([...$q, 'exclude' => $self->id]))->json('conflicts'))->toBeEmpty();
});

test('repeating events count on every occurrence', function () {
    $owner = createAdminUser();
    $alex = FamilyMember::factory()->create(['user_id' => $owner->id]);
    busyEvent($owner, [$alex->id], 'Practice', '2027-03-01 16:00:00', '2027-03-01 17:00:00', ['rrule' => 'FREQ=WEEKLY;BYDAY=TU']);

    $res = $this->actingAs($owner)->getJson('/events/conflicts?'.http_build_query([
        'start' => '2027-03-09T16:15:00Z', 'end' => '2027-03-09T16:45:00Z', 'member_ids' => [$alex->id],
    ]));
    expect($res->json('conflicts'))->toHaveCount(1)->and($res->json('conflicts.0.title'))->toBe('Practice');
});

test('people from another family cannot be queried', function () {
    $owner = createAdminUser();
    $other = createAdminUser();
    $theirs = FamilyMember::factory()->create(['user_id' => $other->id]);

    $this->actingAs($owner)->getJson('/events/conflicts?'.http_build_query([
        'start' => '2027-03-02T16:00:00Z', 'end' => '2027-03-02T17:00:00Z', 'member_ids' => [$theirs->id],
    ]))->assertUnprocessable();
});

test('free times skip busy blocks and need everyone to be free', function () {
    Carbon::setTestNow('2027-03-01 06:00:00');
    $owner = createAdminUser();
    $owner->forceFill(['timezone' => 'UTC'])->save();
    $alex = FamilyMember::factory()->create(['user_id' => $owner->id]);
    $jane = FamilyMember::factory()->create(['user_id' => $owner->id]);
    // Monday 8:00-12:00 Alex busy, 12:00-17:00 Jane busy.
    busyEvent($owner, [$alex->id], 'School', '2027-03-01 08:00:00', '2027-03-01 12:00:00');
    busyEvent($owner, [$jane->id], 'Work', '2027-03-01 12:00:00', '2027-03-01 17:00:00');

    $res = $this->actingAs($owner)->getJson('/events/free-times?'.http_build_query([
        'member_ids' => [$alex->id, $jane->id], 'minutes' => 60, 'days' => 1, 'timezone' => 'UTC',
    ]))->assertOk();

    $starts = collect($res->json('slots'))->map(fn ($s) => Carbon::parse($s['starts_at'])->format('H:i'))->all();
    expect($starts)->toBe(['17:00']);

    // Only Alex: he is free from noon.
    $solo = $this->actingAs($owner)->getJson('/events/free-times?'.http_build_query([
        'member_ids' => [$alex->id], 'minutes' => 60, 'days' => 1, 'timezone' => 'UTC',
    ]));
    expect(Carbon::parse($solo->json('slots.0.starts_at'))->format('H:i'))->toBe('12:00');
    Carbon::setTestNow();
});

test('free times validate their input', function () {
    $owner = createAdminUser();
    $this->actingAs($owner)->getJson('/events/free-times?minutes=60')->assertUnprocessable();
});
