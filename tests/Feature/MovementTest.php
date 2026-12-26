<?php

use App\Models\FamilyMember;
use App\Models\MovementChallenge;
use App\Models\MovementLog;
use App\Models\PersonalWeight;
use App\Models\User;
use App\Notifications\PushAlert;
use App\Services\MovementService;
use Illuminate\Support\Facades\Notification;

function movementFamily(): array
{
    $owner = createAdminUser();
    $owner->forceFill(['timezone' => 'UTC'])->save();
    $sam = FamilyMember::factory()->create(['user_id' => $owner->id, 'name' => 'Sam', 'nickname' => null]);
    $kid = User::factory()->create();
    $kid->assignRole('child');
    $sam->update(['linked_user_id' => $kid->id]);

    return [$owner, $sam, $kid];
}

test('a child logs their own minutes but not somebody else\'s, and a parent can log for anyone', function () {
    [$owner, $sam, $kid] = movementFamily();
    $other = FamilyMember::factory()->create(['user_id' => $owner->id, 'name' => 'Pat', 'nickname' => null]);
    $body = fn ($member) => ['family_member_id' => $member->id, 'kind' => 'walk', 'minutes' => 30, 'logged_on' => now()->toDateString()];

    $this->actingAs($kid)->postJson('/movement/logs', $body($sam))->assertCreated();
    $this->actingAs($kid)->postJson('/movement/logs', $body($other))->assertForbidden();
    $this->actingAs($owner)->postJson('/movement/logs', $body($other))->assertCreated();

    expect(MovementLog::count())->toBe(2)->and(MovementLog::first()->user_id)->toBe($owner->id);
    $this->actingAs($kid)->get('/movement')->assertOk()->assertInertia(fn ($p) => $p->component('movement/Index')->where('week.minutes', 60)->where('me', $sam->id));
});

test('minutes, dates and kinds are validated and another family\'s members are refused', function () {
    [$owner, $sam] = movementFamily();
    $stranger = FamilyMember::factory()->create();
    $this->actingAs($owner);
    $ok = ['family_member_id' => $sam->id, 'kind' => 'run', 'minutes' => 20, 'logged_on' => now()->toDateString()];

    $this->postJson('/movement/logs', [...$ok, 'minutes' => 0])->assertUnprocessable();
    $this->postJson('/movement/logs', [...$ok, 'minutes' => 601])->assertUnprocessable();
    $this->postJson('/movement/logs', [...$ok, 'kind' => 'bogus'])->assertUnprocessable();
    $this->postJson('/movement/logs', [...$ok, 'logged_on' => now()->addDays(2)->toDateString()])->assertUnprocessable();
    $this->postJson('/movement/logs', [...$ok, 'logged_on' => now()->subDays(40)->toDateString()])->assertUnprocessable();
    $this->postJson('/movement/logs', [...$ok, 'family_member_id' => $stranger->id])->assertUnprocessable();
    expect(MovementLog::count())->toBe(0);
});

test('pet walks and park visits count by themselves, as estimates', function () {
    [$owner, $sam, $kid] = movementFamily();
    $pet = $owner->pets()->create(['name' => 'Biscuit', 'species' => 'dog']);
    $walk = $pet->logs()->make(['kind' => 'walk', 'logged_at' => now(), 'minutes' => null]);
    $walk->user_id = $owner->id;
    $walk->logged_by = $kid->id;
    $walk->save();
    $feed = $pet->logs()->make(['kind' => 'feeding', 'logged_at' => now()]);
    $feed->user_id = $owner->id;
    $feed->save();

    $park = $owner->places()->create(['name' => 'Lakeside', 'category' => 'park', 'status' => 'been']);
    $cafe = $owner->places()->create(['name' => 'Diner', 'category' => 'restaurant', 'status' => 'been']);
    foreach ([$park, $cafe] as $place) {
        $v = $place->visits()->make(['visited_on' => now()->toDateString()]);
        $v->user_id = $owner->id;
        $v->save();
    }

    $entries = app(MovementService::class)->entries($owner, now()->subDay()->toDateString(), now()->toDateString());
    expect($entries)->toHaveCount(2)
        ->and($entries->firstWhere('source', 'pet')['member_id'])->toBe($sam->id)
        ->and($entries->firstWhere('source', 'pet')['minutes'])->toBe(15)
        ->and($entries->firstWhere('source', 'pet')['label'])->toBe('Walked Biscuit')
        ->and($entries->firstWhere('source', 'place')['minutes'])->toBe(45)
        ->and($entries->firstWhere('source', 'place')['member_id'])->toBeNull();
});

test('a challenge is set by parents, fills up, and is announced once', function () {
    Notification::fake();
    [$owner, $sam, $kid] = movementFamily();
    $this->actingAs($kid)->postJson('/movement/challenges', ['title' => 'x', 'target_minutes' => 100, 'starts_on' => now()->toDateString(), 'ends_on' => now()->addDays(5)->toDateString()])->assertForbidden();
    $this->actingAs($owner)->postJson('/movement/challenges', ['title' => 'Move', 'target_minutes' => 60, 'starts_on' => now()->toDateString(), 'ends_on' => now()->addDays(5)->toDateString(), 'reward' => 'Pizza'])->assertCreated();
    $this->actingAs($owner)->postJson('/movement/challenges', ['title' => 'Bad', 'target_minutes' => 60, 'starts_on' => now()->toDateString(), 'ends_on' => now()->subDay()->toDateString()])->assertUnprocessable();

    $this->actingAs($kid)->postJson('/movement/logs', ['family_member_id' => $sam->id, 'kind' => 'play', 'minutes' => 40, 'logged_on' => now()->toDateString()])->assertCreated();
    $this->actingAs($kid)->get('/movement')->assertInertia(fn ($p) => $p->where('challenge.minutes', 40)->where('challenge.percent', 66)->where('challenge.done', false));
    Notification::assertNothingSent();

    $this->actingAs($kid)->postJson('/movement/logs', ['family_member_id' => $sam->id, 'kind' => 'play', 'minutes' => 30, 'logged_on' => now()->toDateString()])->assertCreated();
    $this->actingAs($kid)->postJson('/movement/logs', ['family_member_id' => $sam->id, 'kind' => 'play', 'minutes' => 30, 'logged_on' => now()->toDateString()])->assertCreated();
    expect(MovementChallenge::first()->completed_at)->not->toBeNull();
    Notification::assertSentToTimes($owner, PushAlert::class, 1);

    $this->actingAs($owner)->get('/movement')->assertInertia(fn ($p) => $p->where('challenge.done', true)->where('challenge.percent', 100));
});

test('entries can be removed by their author or a parent, and families are isolated', function () {
    [$owner, $sam, $kid] = movementFamily();
    $mine = $owner->movementLogs()->make(['family_member_id' => $sam->id, 'kind' => 'walk', 'minutes' => 10, 'logged_on' => now()->toDateString()]);
    $mine->created_by = $kid->id;
    $mine->save();
    $parents = $owner->movementLogs()->make(['family_member_id' => $sam->id, 'kind' => 'walk', 'minutes' => 10, 'logged_on' => now()->toDateString()]);
    $parents->created_by = $owner->id;
    $parents->save();

    $this->actingAs(createAdminUser())->deleteJson("/movement/logs/{$mine->id}")->assertForbidden();
    $this->actingAs($kid)->deleteJson("/movement/logs/{$parents->id}")->assertForbidden();
    $this->actingAs($kid)->deleteJson("/movement/logs/{$mine->id}")->assertNoContent();
    $this->actingAs($owner)->deleteJson("/movement/logs/{$parents->id}")->assertNoContent();
});

test('the private weight log belongs to one login, is encrypted, and is closed to children', function () {
    [$owner, $sam, $kid] = movementFamily();
    $parent = createUserWithRole('parent');

    $this->actingAs($owner)->postJson('/my-weight', ['weighed_on' => now()->toDateString(), 'weight_kg' => 80.5])->assertCreated();
    $this->actingAs($owner)->postJson('/my-weight', ['weighed_on' => now()->toDateString(), 'weight_kg' => 80.1])->assertCreated(); // same day replaces
    expect(PersonalWeight::count())->toBe(1);
    $raw = (string) DB::table('personal_weights')->value('weight_kg');
    expect($raw)->not->toBe('80.1')->and(is_numeric($raw))->toBeFalse()->and(json_decode((string) base64_decode($raw), true))->toHaveKeys(['iv', 'value', 'mac']); // an encrypted payload, not the number

    $this->actingAs($owner)->get('/my-weight')->assertInertia(fn ($p) => $p->component('movement/Weight')->has('entries', 1)->where('entries.0.kg', 80.1));

    // Another adult, even in the same family, sees none of it and cannot touch it.
    $id = PersonalWeight::first()->id;
    $this->actingAs($parent)->get('/my-weight')->assertInertia(fn ($p) => $p->has('entries', 0));
    $this->actingAs($parent)->deleteJson("/my-weight/{$id}")->assertNotFound();

    $this->actingAs($kid)->get('/my-weight')->assertForbidden();
    $this->actingAs($kid)->postJson('/my-weight', ['weighed_on' => now()->toDateString(), 'weight_kg' => 40])->assertForbidden();

    $this->actingAs($owner)->postJson('/my-weight', ['weighed_on' => now()->toDateString(), 'weight_kg' => 5])->assertUnprocessable();
    $this->actingAs($owner)->deleteJson("/my-weight/{$id}")->assertNoContent();
});

test('nobody can log more than twelve hours in a day', function () {
    [$owner, $sam, $kid] = movementFamily();
    $today = now()->toDateString();
    $log = fn ($minutes) => $this->actingAs($kid)->postJson('/movement/logs', ['family_member_id' => $sam->id, 'kind' => 'play', 'minutes' => $minutes, 'logged_on' => $today]);

    $log(600)->assertCreated();
    $log(120)->assertCreated(); // exactly 720
    $log(1)->assertUnprocessable();
    expect(MovementLog::count())->toBe(2);
});

test('movement shows on the report card, the weekly recap and the wall display', function () {
    [$owner, $sam, $kid] = movementFamily();
    $this->actingAs($owner)->postJson('/movement/challenges', ['title' => 'Move', 'target_minutes' => 100, 'starts_on' => now()->subDays(2)->toDateString(), 'ends_on' => now()->addDays(5)->toDateString()])->assertCreated();
    $this->actingAs($kid)->postJson('/movement/logs', ['family_member_id' => $sam->id, 'kind' => 'play', 'minutes' => 40, 'logged_on' => now()->toDateString()])->assertCreated();

    $card = app(App\Services\ReportCardService::class)->week($owner->fresh(), Carbon\Carbon::parse(now()->startOfWeek()->toDateTimeString()));
    $mine = collect($card['members'])->firstWhere('id', $sam->id);
    expect($mine['chores']['moved'])->toBe(['minutes' => 40, 'days' => 1]);

    $recap = app(App\Services\WeeklyRecapService::class)->build($owner->fresh(), Carbon\Carbon::parse(now()->endOfWeek()->toDateTimeString()));
    expect($recap['movement']['minutes'])->toBe(40)->and($recap['movement']['challenge']['percent'])->toBe(40);

    $this->actingAs($owner)->get('/display')->assertInertia(fn ($p) => $p->where('movement.minutes', 40)->where('movement.percent', 40));
});

test('the family streak counts days in a row and waits for today', function () {
    [$owner, $sam, $kid] = movementFamily();
    $log = fn (int $daysAgo) => (new MovementLog)->forceFill(['user_id' => $owner->id, 'family_member_id' => $sam->id, 'kind' => 'play', 'minutes' => 20, 'logged_on' => now()->subDays($daysAgo)->toDateString(), 'created_by' => $kid->id])->save();
    $svc = app(MovementService::class);

    expect($svc->familyStreak($owner->fresh()))->toBe(0);
    foreach ([1, 2, 3] as $d) {
        $log($d);
    }
    expect($svc->familyStreak($owner->fresh()))->toBe(3); // today not over yet: still 3
    $log(0);
    expect($svc->familyStreak($owner->fresh()))->toBe(4);
    $log(5); // a gap at 4 days ago: the older day doesn't count
    expect($svc->familyStreak($owner->fresh()))->toBe(4);
});
