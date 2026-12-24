<?php

use App\Models\FamilyMember;
use App\Models\Medication;
use App\Notifications\PushAlert;
use App\Services\HeadsUp;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;

afterEach(fn () => Carbon::setTestNow());

function giveMed($owner): Medication
{
    $kid = FamilyMember::factory()->create(['user_id' => $owner->id, 'name' => 'Sam', 'nickname' => null]);

    return $owner->medications()->create(['family_member_id' => $kid->id, 'name' => 'Amoxicillin', 'dose' => '5 ml', 'times' => ['08:00'], 'starts_on' => '2026-06-01', 'ends_on' => '2026-06-14']);
}

// ── push buttons ────────────────────────────────────────────────────────────
test('the dose reminder carries a Mark given button that works from a signed link', function () {
    Notification::fake();
    Carbon::setTestNow('2026-06-10 13:05:00');
    $owner = createAdminUser();
    $owner->forceFill(['timezone' => 'America/Chicago'])->save();
    $med = giveMed($owner);

    $this->artisan('medications:remind')->assertSuccessful();
    $url = null;
    Notification::assertSentTo($owner, PushAlert::class, function ($n) use (&$url) {
        $url = $n->actions['given']['url'] ?? null;

        return $url !== null;
    });

    $this->post($url)->assertOk();
    $this->post($url)->assertOk(); // a repeat changes nothing
    expect($med->doses()->count())->toBe(1);
    expect($med->doses()->first()->given_by)->toBe($owner->id);
});

test('a push button link is refused when forged, expired, or for another family', function () {
    Carbon::setTestNow('2026-06-10 13:05:00');
    $owner = createAdminUser();
    $other = createAdminUser();
    $med = giveMed($owner);

    $this->post("/push-action/dose/{$med->id}/{$owner->id}?time=08:00")->assertForbidden(); // unsigned

    $theirs = URL::temporarySignedRoute('push-action.dose', now()->addHour(), ['id' => $med->id, 'user' => $other->id, 'time' => '08:00']);
    $this->post($theirs)->assertForbidden(); // signed, but that person is not in this family

    $old = URL::temporarySignedRoute('push-action.dose', now()->addMinutes(5), ['id' => $med->id, 'user' => $owner->id, 'time' => '08:00']);
    Carbon::setTestNow('2026-06-10 18:00:00');
    $this->post($old)->assertForbidden(); // expired
    expect($med->doses()->count())->toBe(0);
});

// ── weather warnings ────────────────────────────────────────────────────────
test('severe warnings are pushed once to the family and shown in Heads up from the cache', function () {
    Notification::fake();
    Cache::flush();
    $reply = ['features' => [
        ['properties' => ['id' => 'urn:a1', 'event' => 'Tornado Warning', 'headline' => 'Tornado Warning issued until 5 PM', 'severity' => 'Extreme']],
        ['properties' => ['id' => 'urn:a2', 'event' => 'Wind Advisory', 'headline' => 'Wind Advisory', 'severity' => 'Minor']],
    ]];
    Http::fake(['api.weather.gov/*' => Http::response($reply)]);
    $owner = createAdminUser();
    $owner->forceFill(['weather_location' => 'Austin, Texas, US', 'weather_lat' => 30.27, 'weather_lon' => -97.74])->save();

    expect(app(HeadsUp::class)->for($owner))->not->toContain(fn ($i) => str_starts_with($i['key'], 'weather'));
    $this->artisan('weather:alerts')->assertSuccessful();
    Notification::assertSentToTimes($owner, PushAlert::class, 1);
    Notification::assertSentTo($owner, PushAlert::class, fn ($n) => str_contains($n->title, 'Tornado Warning'));
    Http::assertSent(fn ($r) => str_starts_with($r->url(), 'https://api.weather.gov/') && str_contains($r->url(), '30.27') && ! str_contains($r->url(), $owner->email));

    $this->artisan('weather:alerts')->assertSuccessful();
    Notification::assertSentToTimes($owner, PushAlert::class, 1); // not again

    $items = collect(app(HeadsUp::class)->for($owner))->where('key', 'weather-0');
    expect($items)->toHaveCount(1)->and($items->first()['tone'])->toBe('danger');
});

test('outside the US, or when NWS is down, there is simply nothing', function () {
    Notification::fake();
    Cache::flush();
    $reply = ['body' => ['title' => 'Not found'], 'status' => 404];
    Http::fake(function () use (&$reply) {
        return Http::response($reply['body'], $reply['status']);
    });
    $owner = createAdminUser();
    $owner->forceFill(['weather_location' => 'Paris', 'weather_lat' => 48.85, 'weather_lon' => 2.35])->save();
    $this->artisan('weather:alerts')->assertSuccessful();
    $reply = ['body' => 'down', 'status' => 500];
    Cache::flush();
    $this->artisan('weather:alerts')->assertSuccessful();
    Notification::assertNothingSent();
});

// ── books ───────────────────────────────────────────────────────────────────
test('book titles are suggested from Open Library, an ISBN is looked up as one, only the text is sent', function () {
    $reply = ['body' => ['docs' => [
        ['title' => "Charlotte's Web", 'author_name' => ['E. B. White'], 'first_publish_year' => 1952],
        ['title' => "Charlotte's Web", 'author_name' => ['Someone'], 'first_publish_year' => 2001],
        ['title' => 'Charlotte Sometimes'],
    ]], 'status' => 200];
    Http::fake(function () use (&$reply) {
        return Http::response($reply['body'], $reply['status']);
    });
    $owner = createAdminUser();

    $this->actingAs($owner)->getJson('/school/books?q=charlotte')->assertOk()
        ->assertJsonCount(2, 'books')->assertJsonPath('books.0.author', 'E. B. White')->assertJsonPath('books.0.year', 1952);
    $this->actingAs($owner)->getJson('/school/books?q=978-0-06-440055-8')->assertOk();
    Http::assertSent(fn ($r) => str_contains(urldecode($r->url()), 'isbn:9780064400558') && $r->hasHeader('User-Agent', 'FamilyApp/1.0'));

    $reply = ['body' => 'down', 'status' => 500];
    $this->actingAs($owner)->getJson('/school/books?q=anything')->assertStatus(503);
});

// ── checklist ───────────────────────────────────────────────────────────────
test('a checklist is per person and weekday, ticks set rather than flip, and stays in the family', function () {
    Carbon::setTestNow('2026-06-10 15:00:00'); // a Wednesday
    $owner = createAdminUser();
    $other = createAdminUser();
    $kid = FamilyMember::factory()->create(['user_id' => $owner->id, 'name' => 'Sam', 'nickname' => null]);
    $theirs = FamilyMember::factory()->create(['user_id' => $other->id]);

    $this->actingAs($owner)->postJson('/checklist/items', ['family_member_id' => $theirs->id, 'title' => 'x'])->assertUnprocessable();
    $lunch = $this->actingAs($owner)->postJson('/checklist/items', ['family_member_id' => $kid->id, 'title' => 'Lunch box'])->assertCreated()->json('id');
    $this->actingAs($owner)->postJson('/checklist/items', ['family_member_id' => $kid->id, 'title' => 'Gym bag', 'days' => [2, 4]])->assertCreated(); // Tue, Thu
    $this->actingAs($owner)->postJson('/checklist/items', ['family_member_id' => $kid->id, 'title' => 'Band', 'days' => [3]])->assertCreated(); // Wed

    $this->actingAs($owner)->get('/checklist?member='.$kid->id)->assertOk()->assertInertia(fn ($p) => $p
        ->component('checklist/Index')->has('items', 2)->where('items.0.title', 'Lunch box')->where('items.1.title', 'Band')->has('all_items', 3));

    $this->actingAs($owner)->postJson("/checklist/items/{$lunch}/tick", ['done' => true])->assertOk();
    $this->actingAs($owner)->postJson("/checklist/items/{$lunch}/tick", ['done' => true])->assertOk(); // repeat is harmless
    $this->actingAs($owner)->get('/checklist?member='.$kid->id)->assertInertia(fn ($p) => $p->where('items.0.done', true)->where('members', fn ($m) => collect($m)->firstWhere('name', 'Sam')['left'] === 1));
    $this->actingAs($owner)->postJson("/checklist/items/{$lunch}/tick", ['done' => false])->assertOk();
    $this->actingAs($owner)->get('/checklist?member='.$kid->id)->assertInertia(fn ($p) => $p->where('items.0.done', false));

    // Another family can neither tick nor delete it.
    $this->actingAs($other)->postJson("/checklist/items/{$lunch}/tick", ['done' => true])->assertForbidden();
    $this->actingAs($other)->deleteJson("/checklist/items/{$lunch}")->assertForbidden();
    $this->actingAs($owner)->deleteJson("/checklist/items/{$lunch}")->assertOk();
});

test('kids tick but cannot write the list, and school work due soon appears by itself', function () {
    Carbon::setTestNow('2026-06-10 15:00:00');
    $owner = createAdminUser();
    $kidUser = App\Models\User::factory()->create();
    $kidUser->assignRole('child');
    $kid = FamilyMember::factory()->create(['user_id' => $owner->id, 'name' => 'Sam', 'nickname' => null, 'linked_user_id' => $kidUser->id]);
    $item = new App\Models\ChecklistItem(['family_member_id' => $kid->id, 'title' => 'Lunch box']);
    $item->user_id = $owner->id;
    $item->save();
    $work = $owner->schoolItems()->create(['family_member_id' => $kid->id, 'kind' => 'assignment', 'title' => 'Fractions', 'due_on' => '2026-06-11']);

    $this->actingAs($kidUser)->postJson('/checklist/items', ['family_member_id' => $kid->id, 'title' => 'x'])->assertForbidden();
    $this->actingAs($kidUser)->postJson("/checklist/items/{$item->id}/tick", ['done' => true])->assertOk();
    $this->actingAs($kidUser)->get('/checklist')->assertInertia(fn ($p) => $p->where('selected', $kid->id)->has('school', 1)->where('school.0.when', 'tomorrow'));
});

// ── the week sheet ──────────────────────────────────────────────────────────
test('the week page lists school work on the day it is due', function () {
    Carbon::setTestNow('2027-03-10 15:00:00');
    $owner = createAdminUser();
    $kid = FamilyMember::factory()->create(['user_id' => $owner->id, 'name' => 'Sam', 'nickname' => null]);
    $owner->schoolItems()->create(['family_member_id' => $kid->id, 'kind' => 'assignment', 'title' => 'Fractions', 'due_on' => '2027-03-11']);
    $done = $owner->schoolItems()->create(['family_member_id' => $kid->id, 'kind' => 'assignment', 'title' => 'Old news', 'due_on' => '2027-03-11']);
    $done->forceFill(['done_at' => now()])->save();

    $this->actingAs($owner)->get('/meeting?week=2027-03-08')->assertInertia(fn ($p) => $p
        ->has('days.3.school', 1)->where('days.3.school.0.title', 'Fractions')->where('days.3.school.0.who', 'Sam'));
});
