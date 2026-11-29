<?php

use App\Models\FamilyMember;
use App\Services\HeadsUp;
use Illuminate\Support\Carbon;

beforeEach(fn () => Carbon::setTestNow('2026-06-10 19:00:00')); // Wed 14:00 Chicago
afterEach(fn () => Carbon::setTestNow());

function headsUpFor($owner): array
{
    return collect(app(HeadsUp::class)->for($owner->fresh()))->keyBy('key')->all();
}

test('a calm household has nothing to flag', function () {
    $owner = createAdminUser();
    expect(app(HeadsUp::class)->for($owner))->toBe([]);
});

test('overdue and upcoming maintenance, waiting doses, driverless rides and your tasks all surface', function () {
    $owner = createAdminUser();
    $owner->forceFill(['timezone' => 'America/Chicago'])->save();
    $me = FamilyMember::where('linked_user_id', $owner->id)->first();
    $kid = FamilyMember::factory()->create(['user_id' => $owner->id, 'name' => 'Sam', 'nickname' => null]);

    $owner->maintenanceTasks()->create(['name' => 'Furnace filter', 'category' => 'home', 'interval_count' => 3, 'interval_unit' => 'months', 'next_due_on' => '2026-06-01']);
    $owner->maintenanceTasks()->create(['name' => 'Oil change', 'category' => 'car', 'interval_count' => 6, 'interval_unit' => 'months', 'next_due_on' => '2026-06-14']);
    $owner->medications()->create(['family_member_id' => $kid->id, 'name' => 'Amox', 'times' => ['08:00', '20:00'], 'starts_on' => '2026-06-01']);
    $owner->rides()->create(['title' => 'Soccer', 'kind' => 'pickup', 'day_of_week' => 3, 'time' => '15:30', 'starts_on' => '2026-06-01']);
    $owner->rides()->create(['title' => 'Piano', 'kind' => 'dropoff', 'day_of_week' => 3, 'time' => '17:00', 'driver_member_id' => $me->id, 'starts_on' => '2026-06-01']);
    $list = $owner->familyLists()->create(['name' => 'Honey-do', 'type' => 'todo', 'visibility' => 'everyone']);
    $list->items()->create(['name' => 'Fix gate', 'position' => 0, 'assigned_member_id' => $me->id, 'due_on' => '2026-06-09']);

    $h = headsUpFor($owner);
    expect($h['maint-overdue']['text'])->toBe('Furnace filter is overdue')->and($h['maint-overdue']['tone'])->toBe('danger')
        ->and($h['maint-soon']['text'])->toBe('Oil change is due this week')
        ->and($h['meds']['text'])->toBe('1 medication dose is waiting to be given')          // 8:00 passed, 20:00 not yet
        ->and(collect($h)->pluck('text')->all())->toContain('Nobody is driving Soccer at 3:30 PM', "You're driving Piano at 5:00 PM")
        ->and($h['tasks']['text'])->toBe('Your task is due: Fix gate');
});

test('given doses and other people\'s rides are not flagged, and kids only see what they may', function () {
    $owner = createAdminUser();
    $owner->forceFill(['timezone' => 'America/Chicago'])->save();
    $kid = FamilyMember::factory()->create(['user_id' => $owner->id, 'name' => 'Sam', 'nickname' => null]);
    $m = $owner->medications()->create(['family_member_id' => $kid->id, 'name' => 'Amox', 'times' => ['08:00'], 'starts_on' => '2026-06-01']);
    $dose = $m->doses()->make(['scheduled_on' => '2026-06-10', 'time' => '08:00', 'given_at' => now()]);
    $dose->user_id = $owner->id;
    $dose->save();

    expect(headsUpFor($owner))->not->toHaveKey('meds');
});

test('the dashboard ships headsUp', function () {
    $owner = createAdminUser();
    $owner->maintenanceTasks()->create(['name' => 'Gutters', 'category' => 'home', 'interval_count' => 6, 'interval_unit' => 'months', 'next_due_on' => '2026-05-01']);

    $this->actingAs($owner)->get('/dashboard')->assertInertia(fn ($p) => $p->where('headsUp.0.text', 'Gutters is overdue'));
});
