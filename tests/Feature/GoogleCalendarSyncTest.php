<?php

use App\Models\Event;
use App\Models\FamilyMember;
use App\Models\GoogleCalendarConnection;
use App\Models\User;
use App\Services\GoogleCalendarSync;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    config(['services.google_calendar.client_id' => 'cid', 'services.google_calendar.client_secret' => 'secret']);
    Cache::flush();
    $this->calls = [];
    $this->google = ['items' => [], 'nextSyncToken' => 'sync-1'];
    $this->nextId = 1;
    $this->authFails = false;

    // One fake for every Google host. (Http::fake keeps the first stub, so a closure reads live state.)
    Http::fake(function ($request) {
        $url = $request->url();
        $method = $request->method();
        if (str_contains($url, 'oauth2.googleapis.com/token')) {
            if ($this->authFails) {
                return Http::response(['error' => 'invalid_grant'], 400);
            }
            $payload = base64_encode(json_encode(['email' => 'mom@example.com']));

            return Http::response(['access_token' => 'at', 'refresh_token' => 'rt', 'id_token' => "x.{$payload}.y"]);
        }
        if (str_contains($url, '/calendar/v3/')) {
            $this->calls[] = [$method, $url, $request->data()];
            if ($method === 'GET') {
                return Http::response($this->google);
            }
            if ($method === 'POST') {
                return Http::response(['id' => 'g'.$this->nextId++, 'etag' => '"new"']);
            }
            if ($method === 'PATCH') {
                return Http::response(['id' => basename(parse_url($url, PHP_URL_PATH)), 'etag' => '"patched"']);
            }

            return Http::response('', 204);
        }

        return Http::response('', 404);
    });
});

function googleOwner(): array
{
    $owner = createAdminUser();
    $owner->forceFill(['timezone' => 'America/New_York'])->save();
    $c = new GoogleCalendarConnection(['google_email' => 'mom@example.com']);
    $c->user_id = $owner->id;
    $c->refresh_token = 'rt';
    $c->save();

    return [$owner, $c];
}

function gcalls($test, string $method): array
{
    return array_values(array_filter($test->calls, fn ($c) => $c[0] === $method));
}

test('connecting stores an encrypted token and the Google email, and checks the sign-in state', function () {
    $owner = createAdminUser();

    $this->actingAs($owner)->get('/calendar/google/connect')->assertRedirectContains('accounts.google.com');
    $state = session('google_state');

    $this->actingAs($owner)->get('/calendar/google/callback?code=abc&state=wrong')->assertRedirect('/calendar/google');
    expect(GoogleCalendarConnection::count())->toBe(0);

    $this->withSession(['google_state' => $state])->actingAs($owner)->get("/calendar/google/callback?code=abc&state={$state}")->assertRedirect('/calendar/google');
    $c = GoogleCalendarConnection::firstOrFail();
    expect($c->user_id)->toBe($owner->id)->and($c->google_email)->toBe('mom@example.com')->and($c->refresh_token)->toBe('rt');
    expect(DB::table('google_calendar_connections')->value('refresh_token'))->not->toContain('rt');
});

test('the page works without Google credentials and tells the owner what to set up', function () {
    config(['services.google_calendar.client_id' => null]);
    $owner = createAdminUser();

    $this->actingAs($owner)->get('/calendar/google')->assertOk()->assertInertia(fn ($p) => $p->where('configured', false)->where('connection', null));
    $this->actingAs($owner)->get('/calendar/google/connect')->assertNotFound();
});

test('people who cannot edit the family cannot connect, sync or disconnect', function () {
    [$owner, $c] = googleOwner();
    $kid = User::factory()->create();
    $kid->assignRole('child');
    FamilyMember::factory()->create(['user_id' => $owner->id, 'linked_user_id' => $kid->id]);

    $this->actingAs($kid)->get('/calendar/google/connect')->assertForbidden();
    $this->actingAs($kid)->post('/calendar/google/sync')->assertForbidden();
    $this->actingAs($kid)->delete('/calendar/google')->assertForbidden();
});

test('pulling brings in timed, all-day and repeating events and removes cancelled ones', function () {
    [$owner, $c] = googleOwner();
    $this->google['items'] = [
        ['id' => 'a', 'etag' => '"1"', 'summary' => 'Dentist', 'start' => ['dateTime' => '2027-03-04T15:00:00-05:00'], 'end' => ['dateTime' => '2027-03-04T16:00:00-05:00']],
        ['id' => 'b', 'etag' => '"1"', 'summary' => 'Field day', 'start' => ['date' => '2027-03-10'], 'end' => ['date' => '2027-03-12']],
        ['id' => 'c', 'etag' => '"1"', 'summary' => 'Piano', 'start' => ['dateTime' => '2027-03-01T17:00:00-05:00'], 'end' => ['dateTime' => '2027-03-01T18:00:00-05:00'],
            'recurrence' => ['RRULE:FREQ=WEEKLY;BYDAY=MO', 'EXDATE;TZID=America/New_York:20270308T170000']],
        ['id' => 'x', 'etag' => '"1"', 'status' => 'cancelled'],
        ['id' => 'inst', 'etag' => '"1"', 'summary' => 'One occurrence', 'recurringEventId' => 'c', 'start' => ['dateTime' => '2027-03-15T17:00:00-05:00'], 'end' => ['dateTime' => '2027-03-15T18:00:00-05:00']],
    ];

    $r = app(GoogleCalendarSync::class)->sync($c->fresh());

    expect($r['pulled'])->toBe(3);
    $dentist = Event::where('google_event_id', 'a')->first();
    expect($dentist->source)->toBe('google')->and($dentist->starts_at->toIso8601String())->toBe('2027-03-04T20:00:00+00:00')->and($dentist->is_all_day)->toBeFalse();

    $field = Event::where('google_event_id', 'b')->first();
    expect($field->is_all_day)->toBeTrue();
    expect($field->starts_at->setTimezone('America/New_York')->toDateString())->toBe('2027-03-10');
    expect($field->ends_at->setTimezone('America/New_York')->toDateString())->toBe('2027-03-11'); // Google's end is exclusive

    $piano = Event::where('google_event_id', 'c')->first();
    expect($piano->rrule)->toBe('FREQ=WEEKLY;BYDAY=MO')->and($piano->recurrence_exceptions)->toHaveCount(1);
    expect(Event::where('google_event_id', 'inst')->exists())->toBeFalse();
    expect($c->fresh()->sync_token)->toBe('sync-1')->and($c->fresh()->last_error)->toBeNull();

    // A cancellation removes it here, without queueing a delete back to Google.
    $this->google = ['items' => [['id' => 'a', 'status' => 'cancelled']], 'nextSyncToken' => 'sync-2'];
    app(GoogleCalendarSync::class)->sync($c->fresh());
    expect(Event::where('google_event_id', 'a')->exists())->toBeFalse();
    expect(DB::table('google_calendar_deletions')->count())->toBe(0);
});

test('pushing sends new events once, then updates, then deletes — and never echoes', function () {
    [$owner, $c] = googleOwner();
    $event = Event::factory()->create(['user_id' => $owner->id, 'title' => 'Soccer', 'starts_at' => now()->addDay()->setTime(22, 0), 'ends_at' => now()->addDay()->setTime(23, 0)]);

    app(GoogleCalendarSync::class)->sync($c->fresh());
    $posts = gcalls($this, 'POST');
    expect($posts)->toHaveCount(1);
    expect($posts[0][2]['summary'])->toBe('Soccer')->and($posts[0][2]['start']['timeZone'])->toBe('America/New_York');
    expect($event->fresh()->google_event_id)->toBe('g1');

    // Nothing changed: the next sync sends nothing.
    $this->calls = [];
    app(GoogleCalendarSync::class)->sync($c->fresh());
    expect(gcalls($this, 'POST'))->toBeEmpty()->and(gcalls($this, 'PATCH'))->toBeEmpty();

    // An edit goes out as a patch.
    $this->calls = [];
    $this->travel(5)->minutes();
    $event->fresh()->update(['title' => 'Soccer (moved)']);
    app(GoogleCalendarSync::class)->sync($c->fresh());
    expect(gcalls($this, 'PATCH'))->toHaveCount(1);
    expect(gcalls($this, 'PATCH')[0][2]['summary'])->toBe('Soccer (moved)');

    // A delete is remembered and sent.
    $this->calls = [];
    $event->fresh()->delete();
    expect(DB::table('google_calendar_deletions')->count())->toBe(1);
    app(GoogleCalendarSync::class)->sync($c->fresh());
    expect(gcalls($this, 'DELETE'))->toHaveCount(1)->and(DB::table('google_calendar_deletions')->count())->toBe(0);
});

test('when both sides changed, the family copy wins and nothing is overwritten by the pull', function () {
    [$owner, $c] = googleOwner();
    $this->google['items'] = [['id' => 'a', 'etag' => '"1"', 'summary' => 'Dentist', 'start' => ['dateTime' => '2027-03-04T15:00:00-05:00'], 'end' => ['dateTime' => '2027-03-04T16:00:00-05:00']]];
    app(GoogleCalendarSync::class)->sync($c->fresh());

    $this->travel(10)->minutes();
    Event::where('google_event_id', 'a')->first()->update(['title' => 'Dentist (family edit)']);
    $this->google = ['items' => [['id' => 'a', 'etag' => '"2"', 'summary' => 'Dentist (google edit)', 'start' => ['dateTime' => '2027-03-04T15:00:00-05:00'], 'end' => ['dateTime' => '2027-03-04T16:00:00-05:00']]], 'nextSyncToken' => 'sync-2'];
    $this->calls = [];

    app(GoogleCalendarSync::class)->sync($c->fresh());

    expect(Event::where('google_event_id', 'a')->value('title'))->toBe('Dentist (family edit)');
    expect(gcalls($this, 'PATCH')[0][2]['summary'])->toBe('Dentist (family edit)');
});

test('subscription, pet and birthday events are never sent to Google', function () {
    [$owner, $c] = googleOwner();
    Event::factory()->create(['user_id' => $owner->id, 'source' => 'subscription']);
    Event::factory()->create(['user_id' => $owner->id, 'source' => 'pet']);
    $member = FamilyMember::factory()->create(['user_id' => $owner->id]);
    Event::factory()->create(['user_id' => $owner->id, 'family_member_id' => $member->id]);

    app(GoogleCalendarSync::class)->sync($c->fresh());

    expect(gcalls($this, 'POST'))->toBeEmpty();
});

test('another family cannot reach or sync this family\'s connection', function () {
    [$owner, $c] = googleOwner();
    $other = createAdminUser();

    $this->actingAs($other)->post('/calendar/google/sync')->assertNotFound();
    $this->actingAs($other)->delete('/calendar/google')->assertNotFound();
    $this->actingAs($other)->get('/calendar/google')->assertInertia(fn ($p) => $p->where('connection', null));
    expect(GoogleCalendarConnection::count())->toBe(1);
});

test('disconnecting keeps the events but forgets the link', function () {
    [$owner, $c] = googleOwner();
    $e = Event::factory()->create(['user_id' => $owner->id]);
    $e->forceFill(['google_event_id' => 'g9', 'google_synced_at' => now()])->saveQuietly();

    $this->actingAs($owner)->delete('/calendar/google')->assertRedirect('/calendar/google');

    expect(GoogleCalendarConnection::count())->toBe(0);
    expect($e->fresh()->google_event_id)->toBeNull();
});

test('a failing Google call is recorded on the connection and the artisan command keeps going', function () {
    [$owner, $c] = googleOwner();
    $this->authFails = true;
    Cache::flush();

    $this->artisan('google:sync')->assertSuccessful();

    expect($c->fresh()->last_error)->not->toBeNull();
});

test('an edited occurrence on Google becomes an exception on the series plus its own event, whatever the order', function () {
    [$owner, $c] = googleOwner();
    $this->google['items'] = [
        // The modified instance arrives BEFORE its series in this batch.
        ['id' => 'c_20270315', 'etag' => '"i1"', 'summary' => 'Piano (moved)', 'recurringEventId' => 'c',
            'originalStartTime' => ['dateTime' => '2027-03-15T17:00:00-04:00'],
            'start' => ['dateTime' => '2027-03-15T19:00:00-04:00'], 'end' => ['dateTime' => '2027-03-15T20:00:00-04:00']],
        ['id' => 'c_20270322', 'etag' => '"i2"', 'status' => 'cancelled', 'recurringEventId' => 'c', 'originalStartTime' => ['dateTime' => '2027-03-22T17:00:00-04:00']],
        ['id' => 'c', 'etag' => '"1"', 'summary' => 'Piano', 'start' => ['dateTime' => '2027-03-01T17:00:00-05:00'], 'end' => ['dateTime' => '2027-03-01T18:00:00-05:00'],
            'recurrence' => ['RRULE:FREQ=WEEKLY;BYDAY=MO']],
    ];

    app(GoogleCalendarSync::class)->sync($c->fresh());

    $series = Event::where('google_event_id', 'c')->first();
    $moved = Event::where('google_event_id', 'c_20270315')->first();
    expect($moved->recurring_event_id)->toBe($series->id)
        ->and($moved->rrule)->toBeNull()
        ->and($moved->starts_at->setTimezone('America/New_York')->format('H:i'))->toBe('19:00')
        ->and($series->recurrence_exceptions)->toHaveCount(2);
    expect(Event::where('google_event_id', 'c_20270322')->exists())->toBeFalse();

    // Nothing is echoed back to Google just for having pulled it.
    $this->calls = [];
    app(GoogleCalendarSync::class)->sync($c->fresh());
    expect(gcalls($this, 'POST'))->toBe([])->and(gcalls($this, 'PATCH'))->toBe([]);

    // A later edit of the series on Google keeps our exception on the moved day.
    $this->google['items'] = [['id' => 'c', 'etag' => '"2"', 'summary' => 'Piano lessons', 'start' => ['dateTime' => '2027-03-01T17:00:00-05:00'], 'end' => ['dateTime' => '2027-03-01T18:00:00-05:00'], 'recurrence' => ['RRULE:FREQ=WEEKLY;BYDAY=MO']]];
    app(GoogleCalendarSync::class)->sync($c->fresh());
    $series->refresh();
    expect($series->title)->toBe('Piano lessons')->and($series->recurrence_exceptions)->toHaveCount(2);
});

test('a single occurrence edited here is pushed to Google as its own event, next to the series exception', function () {
    [$owner, $c] = googleOwner();
    $series = new Event(['title' => 'Piano', 'starts_at' => '2027-03-01 22:00:00', 'ends_at' => '2027-03-01 23:00:00', 'is_all_day' => false, 'rrule' => 'FREQ=WEEKLY;BYDAY=MO', 'timezone' => 'America/New_York']);
    $series->user_id = $owner->id;
    $series->save();

    $exception = app(\App\Services\RecurringEventService::class)->editSingleOccurrence($series, '2027-03-15T22:00:00+00:00', ['title' => 'Piano (moved)', 'starts_at' => '2027-03-15 23:00:00', 'ends_at' => '2027-03-16 00:00:00']);

    app(GoogleCalendarSync::class)->sync($c->fresh());

    $bodies = collect(gcalls($this, 'POST'))->pluck(2);
    expect($bodies->pluck('summary')->sort()->values()->all())->toBe(['Piano', 'Piano (moved)']);
    expect($exception->fresh()->google_event_id)->not->toBeNull();
    $pianoBody = $bodies->firstWhere('summary', 'Piano');
    expect(collect($pianoBody['recurrence'])->contains(fn ($l) => str_starts_with($l, 'EXDATE')))->toBeTrue();
});
