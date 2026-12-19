<?php

use App\Models\Pet;
use App\Models\PetRecord;
use App\Notifications\PushAlert;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

beforeEach(fn () => Carbon::setTestNow('2026-06-10 13:05:00')); // 8:05 in Chicago
afterEach(fn () => Carbon::setTestNow());

function pet($owner, array $over = []): Pet
{
    return $owner->pets()->create(['name' => 'Biscuit', 'species' => 'dog', 'vet_name' => 'Dr. Paws', ...$over]);
}

function chicago()
{
    $owner = createAdminUser();
    $owner->forceFill(['timezone' => 'America/Chicago'])->save();

    return $owner;
}

test('pets are validated and kept inside the family', function () {
    $owner = createAdminUser();
    $other = createAdminUser();

    $this->actingAs($owner)->postJson('/pets', ['name' => 'Biscuit', 'species' => 'dog', 'feeding_times' => ['18:00', '07:30']])->assertCreated();
    expect(Pet::first()->feeding_times)->toBe(['07:30', '18:00'])->and(Pet::first()->user_id)->toBe($owner->id);

    $this->actingAs($owner)->postJson('/pets', ['name' => 'X', 'species' => 'dragon'])->assertUnprocessable();
    $this->actingAs($owner)->postJson('/pets', ['name' => 'X', 'species' => 'cat', 'feeding_times' => ['7am']])->assertUnprocessable();
    $this->actingAs($owner)->postJson('/pets', ['name' => 'X', 'species' => 'cat', 'birthdate' => '2999-01-01'])->assertUnprocessable();

    $p = Pet::first();
    $this->actingAs($other)->get("/pets/{$p->id}")->assertForbidden();
    $this->actingAs($other)->putJson("/pets/{$p->id}", ['name' => 'Hacked', 'species' => 'dog'])->assertForbidden();
    $this->actingAs($other)->deleteJson("/pets/{$p->id}")->assertForbidden();
    $this->actingAs($other)->postJson("/pets/{$p->id}/logs", ['kind' => 'feeding'])->assertForbidden();
    $this->actingAs($other)->postJson("/pets/{$p->id}/weights", ['measured_on' => '2026-06-01', 'weight_kg' => 5])->assertForbidden();
    $this->actingAs($other)->get("/pets/{$p->id}/photo")->assertForbidden();

    $this->actingAs($other)->get('/pets')->assertInertia(fn ($page) => $page->has('pets', 0));
});

test('kids can look and log care but not edit the file or delete', function () {
    $kid = createUserWithRole('child');
    $p = pet($kid->familyOwner());

    $this->actingAs($kid)->get('/pets')->assertOk();
    $this->actingAs($kid)->get("/pets/{$p->id}")->assertOk();
    $this->actingAs($kid)->postJson("/pets/{$p->id}/logs", ['kind' => 'feeding'])->assertCreated();
    $this->actingAs($kid)->putJson("/pets/{$p->id}", ['name' => 'Nope', 'species' => 'dog'])->assertForbidden();
    $this->actingAs($kid)->postJson("/pets/{$p->id}/records", [])->assertForbidden();
    $this->actingAs($kid)->postJson("/pets/{$p->id}/weights", ['measured_on' => '2026-06-01', 'weight_kg' => 5])->assertForbidden();
    $this->actingAs($kid)->deleteJson("/pets/{$p->id}")->assertForbidden();
});

test('records keep costs in cents, sort newest first and total up spend', function () {
    $owner = chicago();
    $p = pet($owner);

    $this->actingAs($owner)->postJson("/pets/{$p->id}/records", ['kind' => 'vaccination', 'title' => 'Rabies', 'occurred_on' => '2026-03-01', 'next_due_on' => '2027-03-01', 'cost' => 45.5])->assertCreated();
    $this->actingAs($owner)->postJson("/pets/{$p->id}/records", ['kind' => 'grooming', 'title' => 'Full groom', 'occurred_on' => '2026-05-01', 'cost' => 60])->assertCreated();
    $this->actingAs($owner)->postJson("/pets/{$p->id}/records", ['kind' => 'vet_visit', 'title' => 'Last year', 'occurred_on' => '2025-05-01', 'cost' => 10])->assertCreated();

    expect(PetRecord::where('title', 'Rabies')->first()->cost_cents)->toBe(4550);

    $this->actingAs($owner)->get("/pets/{$p->id}")->assertInertia(fn ($page) => $page
        ->where('records.0.title', 'Full groom')
        ->where('spend.year_cents', 10550)->where('spend.total_cents', 10550 + 1000)
        ->where('spend.by_kind.grooming', 6000));

    $this->actingAs($owner)->postJson("/pets/{$p->id}/records", ['kind' => 'nope', 'title' => 'x', 'occurred_on' => '2026-03-01'])->assertUnprocessable();
    $this->actingAs($owner)->postJson("/pets/{$p->id}/records", ['kind' => 'vet_visit', 'title' => 'x', 'occurred_on' => '2026-03-01', 'next_due_on' => '2026-02-01'])->assertUnprocessable();
    $this->actingAs($owner)->postJson("/pets/{$p->id}/records", ['kind' => 'vet_visit', 'title' => 'x', 'occurred_on' => '2026-03-01', 'cost' => -5])->assertUnprocessable();

    $other = createAdminUser();
    $r = PetRecord::first();
    $this->actingAs($other)->putJson("/pet-records/{$r->id}", ['kind' => 'other', 'title' => 'x', 'occurred_on' => '2026-03-01'])->assertForbidden();
    $this->actingAs($other)->deleteJson("/pet-records/{$r->id}")->assertForbidden();
    $this->actingAs($owner)->deleteJson("/pet-records/{$r->id}")->assertNoContent();
});

test('activity logs record who and when, and count today', function () {
    $owner = chicago();
    $p = pet($owner);

    $this->actingAs($owner)->postJson("/pets/{$p->id}/logs", ['kind' => 'feeding'])->assertCreated();
    $this->actingAs($owner)->postJson("/pets/{$p->id}/logs", ['kind' => 'walk', 'minutes' => 30])->assertCreated();
    $this->actingAs($owner)->postJson("/pets/{$p->id}/logs", ['kind' => 'walk', 'logged_at' => '2026-06-08 12:00:00', 'minutes' => 20])->assertCreated();
    $this->actingAs($owner)->postJson("/pets/{$p->id}/logs", ['kind' => 'walk', 'logged_at' => '2030-01-01 12:00:00'])->assertUnprocessable();
    $this->actingAs($owner)->postJson("/pets/{$p->id}/logs", ['kind' => 'dance'])->assertUnprocessable();

    $this->actingAs($owner)->get("/pets/{$p->id}")->assertInertia(fn ($page) => $page
        ->where('today_counts.feeding', 1)->where('today_counts.walk', 1)->has('logs', 3)->where('logs.0.by', $owner->name));
    $this->actingAs($owner)->get('/pets')->assertInertia(fn ($page) => $page->where('pets.0.fed_today', 1)->where('pets.0.walked_today', 1));
});

test('midnight in the family timezone, not UTC, decides what counts as today', function () {
    $owner = chicago();
    $p = pet($owner);
    // 02:00 UTC on the 10th is still the 9th in Chicago.
    $this->actingAs($owner)->postJson("/pets/{$p->id}/logs", ['kind' => 'feeding', 'logged_at' => '2026-06-10 02:00:00'])->assertCreated();

    $this->actingAs($owner)->get('/pets')->assertInertia(fn ($page) => $page->where('pets.0.fed_today', 0));
});

test('one weight per day, newest wins, kept metric', function () {
    $owner = createAdminUser();
    $p = pet($owner);
    $this->actingAs($owner)->postJson("/pets/{$p->id}/weights", ['measured_on' => '2026-06-01', 'weight_kg' => 12.5])->assertCreated();
    $this->actingAs($owner)->postJson("/pets/{$p->id}/weights", ['measured_on' => '2026-06-01', 'weight_kg' => 12.8])->assertCreated();
    $this->actingAs($owner)->postJson("/pets/{$p->id}/weights", ['measured_on' => '2026-05-01', 'weight_kg' => 12.0])->assertCreated();
    $this->actingAs($owner)->postJson("/pets/{$p->id}/weights", ['measured_on' => '2026-06-01', 'weight_kg' => 0])->assertUnprocessable();
    $this->actingAs($owner)->postJson("/pets/{$p->id}/weights", ['measured_on' => '2999-06-01', 'weight_kg' => 5])->assertUnprocessable();

    $this->actingAs($owner)->get("/pets/{$p->id}")->assertInertia(fn ($page) => $page
        ->has('weights', 2)->where('weights.0.on', '2026-05-01')->where('weights.1.kg', 12.8));
});

test('pet medication doses can be logged once and un-logged', function () {
    $owner = chicago();
    $p = pet($owner);
    $this->actingAs($owner)->postJson("/pets/{$p->id}/medications", ['name' => 'Heartgard', 'times' => ['20:00', '08:00'], 'starts_on' => '2026-06-01'])->assertCreated();
    $m = $p->medications()->first();
    expect($m->times)->toBe(['08:00', '20:00']);

    $this->actingAs($owner)->postJson("/pet-medications/{$m->id}/dose", ['time' => '08:00', 'given' => true])->assertOk();
    $this->actingAs($owner)->postJson("/pet-medications/{$m->id}/dose", ['time' => '08:00', 'given' => true])->assertOk();
    expect($m->doses()->count())->toBe(1);
    $this->actingAs($owner)->postJson("/pet-medications/{$m->id}/dose", ['time' => '09:00', 'given' => true])->assertUnprocessable();

    $this->actingAs($owner)->get("/pets/{$p->id}")->assertInertia(fn ($page) => $page
        ->where('medications.0.today.0.given', true)->where('medications.0.today.1.given', false));

    $other = createAdminUser();
    $this->actingAs($other)->postJson("/pet-medications/{$m->id}/dose", ['time' => '08:00', 'given' => false])->assertForbidden();
    $this->actingAs($owner)->postJson("/pet-medications/{$m->id}/dose", ['time' => '08:00', 'given' => false])->assertOk();
    expect($m->doses()->count())->toBe(0);
});

test('a pet photo is private, replaceable and removed with the pet', function () {
    $owner = createAdminUser();
    $p = pet($owner);
    $this->actingAs($owner)->post("/pets/{$p->id}/photo", ['photo' => UploadedFile::fake()->image('b.jpg')])->assertCreated();
    $path = $p->fresh()->photo_path;
    expect($path)->not->toBeNull();
    Storage::disk(config('gallery.disk'))->assertExists($path);

    $this->actingAs($owner)->get("/pets/{$p->id}/photo")->assertOk();
    $this->actingAs($owner)->post("/pets/{$p->id}/photo", ['photo' => UploadedFile::fake()->create('x.pdf', 10, 'application/pdf')])->assertSessionHasErrors('photo');
    $this->actingAs(createAdminUser())->get("/pets/{$p->id}/photo")->assertForbidden();
    $this->actingAs($owner)->get('/pets')->assertInertia(fn ($page) => $page->whereNot('pets.0.photo_url', null)->missing('pets.0.photo_path'));

    $this->actingAs($owner)->deleteJson("/pets/{$p->id}")->assertNoContent();
    Storage::disk(config('gallery.disk'))->assertMissing($path);
    expect(Pet::count())->toBe(0);
});

test('deleting a pet removes its records, logs and weights', function () {
    $owner = createAdminUser();
    $p = pet($owner);
    $this->actingAs($owner)->postJson("/pets/{$p->id}/records", ['kind' => 'other', 'title' => 'x', 'occurred_on' => '2026-03-01']);
    $this->actingAs($owner)->postJson("/pets/{$p->id}/logs", ['kind' => 'walk']);
    $this->actingAs($owner)->postJson("/pets/{$p->id}/weights", ['measured_on' => '2026-06-01', 'weight_kg' => 5]);
    $this->actingAs($owner)->deleteJson("/pets/{$p->id}")->assertNoContent();

    expect(PetRecord::count())->toBe(0)->and(DB::table('pet_logs')->count())->toBe(0)->and(DB::table('pet_weights')->count())->toBe(0);
});

test('grown-ups are reminded of pet meds, silenced once logged', function () {
    Notification::fake();
    $owner = chicago();
    $p = pet($owner);
    $m = $p->medications()->make(['name' => 'Heartgard', 'dose' => '1 chew', 'times' => ['08:00'], 'starts_on' => '2026-06-01', 'is_active' => true]);
    $m->user_id = $owner->id;
    $m->save();

    $this->artisan('pets:remind')->assertSuccessful();
    Notification::assertSentToTimes($owner, PushAlert::class, 1);
    Notification::assertSentTo($owner, PushAlert::class, fn ($n) => $n->title === 'Biscuit: Heartgard');
    $this->artisan('pets:remind');
    Notification::assertSentToTimes($owner, PushAlert::class, 1);

    Carbon::setTestNow('2026-06-10 13:35:00');
    $this->actingAs($owner)->postJson("/pet-medications/{$m->id}/dose", ['time' => '08:00', 'given' => true]);
    $this->artisan('pets:remind');
    Notification::assertSentToTimes($owner, PushAlert::class, 1); // logged → no "still not given?"
});

test('mealtime reminders go quiet once someone has fed the pet', function () {
    Notification::fake();
    $owner = chicago();
    $p = pet($owner, ['feeding_times' => ['08:00'], 'food' => 'Kibble']);

    $this->artisan('pets:remind');
    Notification::assertSentTo($owner, PushAlert::class, fn ($n) => $n->title === 'Time to feed Biscuit' && str_contains($n->body, 'Kibble'));

    Carbon::setTestNow('2026-06-10 13:50:00'); // 8:50, nobody fed → "has it been fed?"
    $this->artisan('pets:remind');
    Notification::assertSentToTimes($owner, PushAlert::class, 2);

    Notification::fake();
    Cache::flush();
    $this->actingAs($owner)->postJson("/pets/{$p->id}/logs", ['kind' => 'feeding']);
    $this->artisan('pets:remind');
    Notification::assertNothingSent();
});

test('vet items are announced a week ahead and on the day, at 9am local, once', function () {
    Notification::fake();
    $owner = chicago();
    $p = pet($owner);
    $r = $p->records()->make(['kind' => 'vaccination', 'title' => 'Rabies', 'occurred_on' => '2025-06-17', 'next_due_on' => '2026-06-17']);
    $r->user_id = $owner->id;
    $r->save();

    Carbon::setTestNow('2026-06-10 13:00:00'); // 8:00 — too early
    $this->artisan('pets:remind');
    Notification::assertNothingSent();

    Carbon::setTestNow('2026-06-10 14:00:00'); // 9:00
    $this->artisan('pets:remind');
    $this->artisan('pets:remind');
    Notification::assertSentToTimes($owner, PushAlert::class, 1);
    Notification::assertSentTo($owner, PushAlert::class, fn ($n) => str_contains($n->title, 'due in a week') && str_contains($n->body, 'Dr. Paws'));

    Carbon::setTestNow('2026-06-17 14:00:00');
    $this->artisan('pets:remind');
    Notification::assertSentToTimes($owner, PushAlert::class, 2);
    Notification::assertSentTo($owner, PushAlert::class, fn ($n) => str_contains($n->title, 'due today'));
});

test('paused pets and finished courses are not nagged about', function () {
    Notification::fake();
    $owner = chicago();
    $p = pet($owner, ['is_active' => false, 'feeding_times' => ['08:00']]);
    $p2 = pet($owner, ['name' => 'Tom']);
    $m = $p2->medications()->make(['name' => 'Old', 'times' => ['08:00'], 'starts_on' => '2026-05-01', 'ends_on' => '2026-06-01', 'is_active' => true]);
    $m->user_id = $owner->id;
    $m->save();

    $this->artisan('pets:remind');
    Notification::assertNothingSent();
});

test('the dashboard heads-up flags overdue vet items, waiting meds and unfed pets', function () {
    $owner = chicago();
    $p = pet($owner, ['feeding_times' => ['06:00']]);
    $r = $p->records()->make(['kind' => 'vaccination', 'title' => 'Rabies', 'occurred_on' => '2025-01-01', 'next_due_on' => '2026-06-01']);
    $r->user_id = $owner->id;
    $r->save();
    $m = $p->medications()->make(['name' => 'Heartgard', 'times' => ['07:00'], 'starts_on' => '2026-06-01', 'is_active' => true]);
    $m->user_id = $owner->id;
    $m->save();

    $keys = collect(app(App\Services\HeadsUp::class)->for($owner))->pluck('key');
    expect($keys)->toContain('pet-overdue', 'pet-meds', 'pet-fed');

    // Renewing the vaccine clears the overdue flag.
    $new = $p->records()->make(['kind' => 'vaccination', 'title' => 'Rabies', 'occurred_on' => '2026-06-05', 'next_due_on' => '2027-06-05']);
    $new->user_id = $owner->id;
    $new->save();
    expect(collect(app(App\Services\HeadsUp::class)->for($owner))->pluck('key'))->not->toContain('pet-overdue');
});
