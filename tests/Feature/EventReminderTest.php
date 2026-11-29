<?php

use App\Models\Event;
use App\Models\FamilyMember;
use App\Notifications\PushAlert;
use App\Services\EventReminderService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    Carbon::setTestNow('2026-06-10 15:00:00');
    Notification::fake();
    $this->owner = createAdminUser();
    $this->owner->forceFill(['timezone' => 'America/Chicago'])->save();
    $this->owner->pushSubscriptions()->create([
        'endpoint' => 'https://push.example/1', 'public_key' => 'k', 'auth_token' => 'a', 'content_encoding' => 'aesgcm',
    ]);
});
afterEach(fn () => Carbon::setTestNow());

function reminderEvent($owner, array $attrs = []): Event
{
    return Event::factory()->create([
        'user_id' => $owner->id, 'title' => 'Dentist', 'is_all_day' => false, 'rrule' => null,
        'starts_at' => '2026-06-10 16:00:00', 'ends_at' => '2026-06-10 17:00:00', 'reminder_minutes' => 60, ...$attrs,
    ]);
}

test('a timed event reminds once, at the right time', function () {
    reminderEvent($this->owner);
    $svc = app(EventReminderService::class);

    expect($svc->run())->toBe(1);
    Notification::assertSentTo($this->owner, PushAlert::class, fn ($n) => $n->title === 'Dentist' && str_starts_with($n->body, 'In 1 hour'));
    expect($svc->run())->toBe(0); // no duplicate on the next tick
});

test('nothing fires before the reminder time or long after it', function () {
    reminderEvent($this->owner, ['starts_at' => '2026-06-10 18:00:00', 'ends_at' => '2026-06-10 19:00:00']); // due 17:00
    reminderEvent($this->owner, ['starts_at' => '2026-06-10 15:30:00', 'ends_at' => '2026-06-10 16:00:00']); // was due 14:30

    expect(app(EventReminderService::class)->run())->toBe(0);
    Notification::assertNothingSent();
});

test('events without a reminder stay quiet', function () {
    reminderEvent($this->owner, ['reminder_minutes' => null]);
    expect(app(EventReminderService::class)->run())->toBe(0);
});

test('an all-day birthday reminds at 9am local the day before, every year', function () {
    // Chicago is UTC-5 in June: 9:00 local = 14:00 UTC.
    Carbon::setTestNow('2026-06-10 14:05:00');
    Event::factory()->create([
        'user_id' => $this->owner->id, 'title' => "Pat's Birthday", 'is_all_day' => true,
        'starts_at' => '2019-06-11 12:00:00', 'ends_at' => '2019-06-11 12:00:00',
        'rrule' => 'FREQ=YEARLY', 'reminder_minutes' => 1440,
    ]);

    expect(app(EventReminderService::class)->run())->toBe(1);
    Notification::assertSentTo($this->owner, PushAlert::class, fn ($n) => $n->body === 'Tomorrow');
});

test('tagged family members get it too, but only people who can see events', function () {
    $kid = createUserWithRole('child');
    $member = FamilyMember::where('linked_user_id', $kid->id)->first();
    $event = reminderEvent($this->owner);
    $event->familyMembers()->attach($member->id);

    app(EventReminderService::class)->run();

    Notification::assertSentTo($this->owner, PushAlert::class);
    Notification::assertSentTo($kid, PushAlert::class);
});

test('a reminder can be set when creating an event, and must be sane', function () {
    $base = ['title' => 'Soccer', 'start_date' => '2026-06-12', 'start_time' => '17:00', 'end_date' => '2026-06-12', 'end_time' => '18:00', 'timezone' => 'UTC'];

    $this->actingAs($this->owner)->postJson('/events', [...$base, 'reminder_minutes' => 30])->assertCreated()->assertJsonPath('reminder_minutes', 30);
    $this->actingAs($this->owner)->postJson('/events', [...$base, 'reminder_minutes' => -5])->assertUnprocessable();
});

test('a family birth date makes a yearly birthday event with a reminder', function () {
    $kid = FamilyMember::factory()->create(['user_id' => $this->owner->id, 'name' => 'Sam', 'nickname' => null]);

    $this->actingAs($this->owner)->patchJson("/growth/members/{$kid->id}", ['birthdate' => '2016-06-01', 'sex' => 'male'])->assertOk();
    $event = Event::where('family_member_id', $kid->id)->first();
    expect($event)->title->toBe("Sam's Birthday")->rrule->toBe('FREQ=YEARLY')->reminder_minutes->toBe(1440)->is_all_day->toBeTrue();

    $this->actingAs($this->owner)->patchJson("/growth/members/{$kid->id}", ['birthdate' => '2016-07-02'])->assertOk();
    expect(Event::where('family_member_id', $kid->id)->count())->toBe(1)
        ->and(Event::where('family_member_id', $kid->id)->first()->starts_at->toDateString())->toBe('2016-07-02');

    $this->actingAs($this->owner)->patchJson("/growth/members/{$kid->id}", ['birthdate' => null])->assertOk();
    expect(Event::where('family_member_id', $kid->id)->count())->toBe(0);
});
