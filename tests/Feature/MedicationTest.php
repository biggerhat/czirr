<?php

use App\Models\FamilyMember;
use App\Models\Medication;
use App\Notifications\PushAlert;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;

beforeEach(fn () => Carbon::setTestNow('2026-06-10 13:05:00')); // 8:05 in Chicago
afterEach(fn () => Carbon::setTestNow());

function med($owner, array $over = []): Medication
{
    $kid = FamilyMember::factory()->create(['user_id' => $owner->id, 'name' => 'Sam', 'nickname' => null]);

    return $owner->medications()->create([
        'family_member_id' => $kid->id, 'name' => 'Amoxicillin', 'dose' => '5 ml', 'times' => ['08:00', '20:00'],
        'starts_on' => '2026-06-01', 'ends_on' => '2026-06-14', ...$over,
    ]);
}

test('medications are validated and kept inside the family', function () {
    $owner = createAdminUser();
    $other = createAdminUser();
    $kid = FamilyMember::factory()->create(['user_id' => $owner->id]);
    $theirs = FamilyMember::factory()->create(['user_id' => $other->id]);
    $body = ['family_member_id' => $kid->id, 'name' => 'Vitamin D', 'times' => ['20:00', '08:00'], 'starts_on' => '2026-06-01'];

    $this->actingAs($owner)->postJson('/health/medications', $body)->assertCreated();
    expect(Medication::first()->times)->toBe(['08:00', '20:00']); // sorted

    $this->actingAs($owner)->postJson('/health/medications', [...$body, 'family_member_id' => $theirs->id])->assertUnprocessable();
    $this->actingAs($owner)->postJson('/health/medications', [...$body, 'times' => ['8am']])->assertUnprocessable();
    $this->actingAs($owner)->postJson('/health/medications', [...$body, 'times' => []])->assertUnprocessable();
    $this->actingAs($owner)->postJson('/health/medications', [...$body, 'ends_on' => '2026-05-01'])->assertUnprocessable();

    $m = Medication::first();
    $this->actingAs($other)->putJson("/health/medications/{$m->id}", $body)->assertForbidden();
    $this->actingAs($other)->postJson("/health/medications/{$m->id}/dose", ['time' => '08:00', 'given' => true])->assertForbidden();
});

test('doses can be logged once and un-logged', function () {
    $owner = createAdminUser();
    $owner->forceFill(['timezone' => 'America/Chicago'])->save();
    $m = med($owner);

    $this->actingAs($owner)->postJson("/health/medications/{$m->id}/dose", ['time' => '08:00', 'given' => true])->assertOk();
    $this->actingAs($owner)->postJson("/health/medications/{$m->id}/dose", ['time' => '08:00', 'given' => true])->assertOk(); // idempotent
    expect($m->doses()->count())->toBe(1)->and($m->doses()->first()->given_by)->toBe($owner->id);

    $this->actingAs($owner)->postJson("/health/medications/{$m->id}/dose", ['time' => '09:00', 'given' => true])->assertUnprocessable();

    $this->actingAs($owner)->get('/health')->assertInertia(fn ($p) => $p
        ->where('medications.0.today.0.given', true)->where('medications.0.today.0.by', $owner->name)->where('medications.0.today.1.given', false));

    $this->actingAs($owner)->postJson("/health/medications/{$m->id}/dose", ['time' => '08:00', 'given' => false])->assertOk();
    expect($m->doses()->count())->toBe(0);
});

test('grown-ups are reminded when a dose is due, and again if it is still not given', function () {
    Notification::fake();
    $owner = createAdminUser();
    $owner->forceFill(['timezone' => 'America/Chicago'])->save();
    med($owner);

    $this->artisan('medications:remind')->assertSuccessful();
    Notification::assertSentToTimes($owner, PushAlert::class, 1);
    Notification::assertSentTo($owner, PushAlert::class, fn ($n) => $n->title === 'Sam: Amoxicillin' && str_contains($n->body, '5 ml'));
    $this->artisan('medications:remind');
    Notification::assertSentToTimes($owner, PushAlert::class, 1); // no repeat

    Carbon::setTestNow('2026-06-10 13:35:00'); // 8:35
    $this->artisan('medications:remind');
    Notification::assertSentToTimes($owner, PushAlert::class, 2);
    Notification::assertSentTo($owner, PushAlert::class, fn ($n) => str_starts_with($n->title, 'Still not given?'));
});

test('a logged dose silences the reminders', function () {
    Notification::fake();
    $owner = createAdminUser();
    $owner->forceFill(['timezone' => 'America/Chicago'])->save();
    $m = med($owner);
    $this->actingAs($owner)->postJson("/health/medications/{$m->id}/dose", ['time' => '08:00', 'given' => true]);

    $this->artisan('medications:remind');
    Notification::assertNothingSent();
});

test('no reminders outside the course dates or when paused; kids are not nagged', function () {
    Notification::fake();
    $owner = createAdminUser();
    $owner->forceFill(['timezone' => 'America/Chicago'])->save();
    med($owner, ['ends_on' => '2026-06-09']);
    med($owner, ['is_active' => false, 'name' => 'Paused']);

    $this->artisan('medications:remind');
    Notification::assertNothingSent();
});

test('kids can neither see nor change the medication list', function () {
    $kid = createUserWithRole('child');
    $this->actingAs($kid)->get('/health')->assertForbidden();
    $this->actingAs($kid)->postJson('/health/medications', [])->assertForbidden();
});
