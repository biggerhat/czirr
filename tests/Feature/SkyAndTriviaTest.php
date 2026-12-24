<?php

use App\Services\SkyService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

beforeEach(fn () => Cache::flush());

function austin($owner): void
{
    $owner->forceFill(['weather_location' => 'Austin, Texas, US', 'weather_lat' => 30.27, 'weather_lon' => -97.74, 'weather_unit' => 'f', 'timezone' => 'America/Chicago'])->save();
}

function noaaStations(): array
{
    return ['stations' => [
        ['id' => '8771450', 'name' => 'Galveston Pier 21', 'lat' => 29.31, 'lng' => -94.79],
        ['id' => '8772447', 'name' => 'Freeport', 'lat' => 28.94, 'lng' => -95.31],
    ]];
}

// ── daylight & moon ─────────────────────────────────────────────────────────
test('sunrise and sunset match the published times, in the viewer\'s timezone', function () {
    $sky = new SkyService;
    // Reference: sunrise-sunset.org for 2026-12-24 (Austin 07:24:43 / 17:36:34 CST, Sydney 05:42 / 20:06 AEDT).
    $austin = $sky->sun(30.27, -97.74, Carbon::create(2026, 12, 24, 0, 0, 0, 'America/Chicago'), 'America/Chicago');
    expect($austin['rise'])->toBe('7:25 AM')->and($austin['set'])->toBe('5:36 PM')->and($austin['day'])->toBe('10h 12m')
        ->and($austin['rise_min'])->toBe(445)->and($austin['set_min'])->toBe(1056);

    $sydney = $sky->sun(-33.87, 151.21, Carbon::create(2026, 12, 24, 0, 0, 0, 'Australia/Sydney'), 'Australia/Sydney');
    expect($sydney['rise'])->toBe('5:42 AM')->and($sydney['set'])->toBe('8:06 PM');

    $polar = $sky->sun(69.65, 18.96, Carbon::create(2026, 12, 24, 0, 0, 0, 'Europe/Oslo'), 'Europe/Oslo');
    expect($polar['rise'])->toBeNull()->and($polar['note'])->toBe('The sun stays down today');
});

test('the moon phase is named and the next full moon found', function () {
    $sky = new SkyService;
    expect($sky->moon(Carbon::create(2026, 12, 24))['name'])->toBe('Full moon')
        ->and($sky->moon(Carbon::create(2026, 12, 24))['illumination'])->toBeGreaterThan(95);
    $m = $sky->moon(Carbon::create(2026, 12, 4));
    expect($m['name'])->toBe('Waning crescent')->and($m['next_full'])->toBe('Dec 24')->and($m['next_new'])->toBe('Dec 9')
        ->and($m['next_full_in'])->toBe(20)->and($m['next_new_in'])->toBe(5)->and($m['phase'])->toBeBetween(0.8, 0.95);
});

// ── tides ───────────────────────────────────────────────────────────────────
test('the nearest tide station supplies today\'s highs and lows, only for coastal places', function () {
    Http::fake(function ($request) {
        if (str_contains($request->url(), 'mdapi')) {
            return Http::response(noaaStations());
        }

        return Http::response(['predictions' => [
            ['t' => '2026-12-24 04:12', 'v' => '2.345', 'type' => 'H'],
            ['t' => '2026-12-24 10:30', 'v' => '0.210', 'type' => 'L'],
        ]]);
    });
    $sky = new SkyService;
    $day = Carbon::create(2026, 12, 24, 0, 0, 0, 'America/Chicago');

    // Near Galveston: found, with times and heights.
    $t = $sky->tides(29.3, -94.8, $day, 'f');
    expect($t['station'])->toBe('Galveston Pier 21')->and($t['unit'])->toBe('ft')
        ->and($t['events'][0])->toBe(['type' => 'High', 'time' => '4:12 AM', 'height' => '2.3 ft', 'minute' => 252, 'value' => 2.35])
        ->and($t['events'][1]['type'])->toBe('Low');
    Http::assertSent(fn ($r) => str_contains($r->url(), 'station=8771450') && $r->hasHeader('User-Agent', 'FamilyApp/1.0'));

    // Austin is far from any station: nothing, and the station list is kept (one list fetch in total).
    expect($sky->tides(30.27, -97.74, $day, 'f'))->toBeNull();
    expect(Http::recorded(fn ($r) => str_contains($r->url(), 'mdapi'))->count())->toBe(1);
});

test('a tide outage is not remembered', function () {
    $reply = ['body' => 'down', 'status' => 500];
    Http::fake(function () use (&$reply) {
        return Http::response($reply['body'], $reply['status']);
    });
    $sky = new SkyService;
    $day = Carbon::create(2026, 12, 24, 0, 0, 0, 'America/Chicago');
    expect($sky->tides(29.3, -94.8, $day, 'f'))->toBeNull();
    $reply = ['body' => noaaStations(), 'status' => 200];
    expect($sky->tides(29.3, -94.8, $day, 'f'))->toBeNull(); // stations found, predictions call now gets the station body (no predictions)
    expect(Cache::get('tide-stations'))->not->toBeNull(); // the list itself was kept after the recovery
});

test('the weather card gets a sky block, and the wall display gets sun and moon without a tide call', function () {
    Http::fake(['api.tidesandcurrents.noaa.gov/*' => Http::response(['stations' => []]), 'api.open-meteo.com/*' => Http::response(['current' => ['temperature_2m' => 54.4, 'weather_code' => 2], 'daily' => ['time' => ['2027-01-04'], 'weather_code' => [61], 'temperature_2m_max' => [49], 'temperature_2m_min' => [35], 'precipitation_probability_max' => [70]]])]);
    $owner = createAdminUser();
    austin($owner);

    $this->actingAs($owner)->getJson('/weather')->assertOk()
        ->assertJsonStructure(['forecast' => ['sky' => ['sun' => ['rise', 'set', 'day'], 'moon' => ['name', 'illumination', 'next_full'], 'tides']]]);

    Cache::flush();
    $before = Http::recorded(fn ($r) => str_contains($r->url(), 'tidesandcurrents'))->count();
    $this->actingAs($owner)->get('/display')->assertInertia(fn ($p) => $p->where('sky.sun.rise', fn ($v) => is_string($v))->where('sky.tides', null)->has('sky.moon.name'));
    expect(Http::recorded(fn ($r) => str_contains($r->url(), 'tidesandcurrents'))->count())->toBe($before);
});

test('the daylight change and the southern-hemisphere flag are included', function () {
    $owner = createAdminUser();
    $owner->forceFill(['weather_location' => 'Sydney', 'weather_lat' => -33.87, 'weather_lon' => 151.21, 'timezone' => 'Australia/Sydney'])->save();
    Http::fake(['api.tidesandcurrents.noaa.gov/*' => Http::response(['stations' => []])]);

    $sky = app(SkyService::class)->forUser($owner, withTides: false);
    expect($sky['moon']['flip'])->toBeTrue()->and($sky['sun']['change_sec'])->toBeInt()->and($sky['sun']['rise_min'])->toBeInt();
    Cache::flush();
    $owner->forceFill(['weather_lat' => 30.27, 'weather_lon' => -97.74])->save();
    expect(app(SkyService::class)->forUser($owner->fresh(), withTides: false)['moon']['flip'])->toBeFalse();
});

test('with no weather location there is no sky', function () {
    $owner = createAdminUser();
    $this->actingAs($owner)->get('/display')->assertInertia(fn ($p) => $p->where('sky', null));
});

// ── trivia ──────────────────────────────────────────────────────────────────
function triviaReply(): array
{
    return ['response_code' => 0, 'results' => [
        ['category' => rawurlencode('Science & Nature'), 'difficulty' => 'hard', 'question' => rawurlencode("What's the symbol for gold?"), 'correct_answer' => 'Au', 'incorrect_answers' => ['Ag', 'Gd', 'Go']],
        ['category' => 'Art', 'difficulty' => 'weird', 'question' => '', 'correct_answer' => 'x', 'incorrect_answers' => ['a', 'b', 'c']],
    ]];
}

test('trivia questions are decoded, shuffled with the right answer tracked, and junk is dropped', function () {
    Http::fake(['opentdb.com/*' => Http::response(triviaReply())]);
    $owner = createAdminUser();

    $q = $this->actingAs($owner)->getJson('/games/trivia/questions?amount=5&category=17&difficulty=hard')->assertOk()->json('questions');
    expect($q)->toHaveCount(1)->and($q[0]['question'])->toBe("What's the symbol for gold?")
        ->and($q[0]['category'])->toBe('Science & Nature')->and($q[0]['difficulty'])->toBe('hard')
        ->and($q[0]['answers'])->toHaveCount(4)->and($q[0]['answers'][$q[0]['correct']])->toBe('Au');
    Http::assertSent(fn ($r) => str_starts_with($r->url(), 'https://opentdb.com/') && $r['category'] == 17 && $r['difficulty'] === 'hard' && ! str_contains($r->url(), $owner->email));
});

test('trivia input is validated and a rate limit or outage is a friendly 503', function () {
    $reply = ['body' => ['response_code' => 5, 'results' => []], 'status' => 200];
    Http::fake(function () use (&$reply) {
        return Http::response($reply['body'], $reply['status']);
    });
    $owner = createAdminUser();

    $this->actingAs($owner)->getJson('/games/trivia/questions?amount=99')->assertUnprocessable();
    $this->actingAs($owner)->getJson('/games/trivia/questions?amount=5&category=1')->assertUnprocessable(); // not an offered topic
    $this->actingAs($owner)->getJson('/games/trivia/questions?amount=5&difficulty=insane')->assertUnprocessable();
    $this->actingAs($owner)->getJson('/games/trivia/questions?amount=5')->assertStatus(503)->assertJsonStructure(['message']);
    $reply = ['body' => 'down', 'status' => 429];
    $this->actingAs($owner)->getJson('/games/trivia/questions?amount=5')->assertStatus(503);
});

test('the trivia page lists the family and the topics, and guests are sent to log in', function () {
    $owner = createAdminUser();
    App\Models\FamilyMember::factory()->create(['user_id' => $owner->id, 'name' => 'Maya']);
    $this->actingAs($owner)->get('/games/trivia')->assertOk()->assertInertia(fn ($p) => $p->component('games/Trivia')->has('categories', 16)->where('members', fn ($m) => collect($m)->contains('name', 'Maya')));
    auth()->logout();
    $this->get('/games/trivia')->assertRedirect('/login');
});
