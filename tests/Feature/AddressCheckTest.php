<?php

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

beforeEach(fn () => Cache::flush());

function censusAnswer(array $matches): array
{
    return ['result' => ['addressMatches' => $matches]];
}

test('a typed address comes back standardised, and only that text is sent', function () {
    Http::fake(['geocoding.geo.census.gov/*' => Http::response(censusAnswer([[
        'matchedAddress' => '4600 SILVER HILL RD, WASHINGTON, DC, 20233',
        'addressComponents' => ['city' => 'WASHINGTON', 'state' => 'DC', 'zip' => '20233'],
    ], [
        'matchedAddress' => '120 NE 1ST AVE, MIAMI, FL, 33132',
        'addressComponents' => ['city' => 'MIAMI', 'state' => 'FL', 'zip' => '33132'],
    ]]))]);

    $this->actingAs(createAdminUser())->getJson('/address/check?q='.urlencode('4600 silver hill road washington dc'))
        ->assertOk()
        ->assertJsonPath('matches.0.formatted', '4600 Silver Hill Rd, Washington, DC 20233')
        ->assertJsonPath('matches.0.line1', '4600 Silver Hill Rd')
        ->assertJsonPath('matches.1.line1', '120 NE 1st Ave');

    Http::assertSent(fn ($r) => str_starts_with($r->url(), 'https://geocoding.geo.census.gov/geocoder/locations/onelineaddress')
        && $r['address'] === '4600 silver hill road washington dc'
        && $r->hasHeader('User-Agent', 'FamilyApp/1.0'));

    // Asking again is served from the cache.
    $this->getJson('/address/check?q='.urlencode('4600 Silver Hill Road Washington DC'))->assertOk();
    Http::assertSentCount(1);
});

test('no match is a friendly 404, too short is refused before the network', function () {
    Http::fake(['*' => Http::response(censusAnswer([]))]);
    $this->actingAs(createAdminUser());

    $this->getJson('/address/check?q='.urlencode('north side of the lake'))->assertNotFound();
    $this->getJson('/address/check?q=abc')->assertStatus(422);
    $this->getJson('/address/check')->assertStatus(422);
    Http::assertSentCount(1);
});

test('an outage is a 503 and is not remembered as "no match"', function () {
    Http::fake(['*' => Http::sequence()->push('', 503)->push(censusAnswer([[
        'matchedAddress' => '1 MAIN ST, SPRINGFIELD, IL, 62701',
        'addressComponents' => ['city' => 'SPRINGFIELD', 'state' => 'IL', 'zip' => '62701'],
    ]]))]);
    $this->actingAs(createAdminUser())->getJson('/address/check?q='.urlencode('1 Main St Springfield IL'))->assertStatus(503);

    $this->getJson('/address/check?q='.urlencode('1 Main St Springfield IL'))->assertOk()
        ->assertJsonPath('matches.0.formatted', '1 Main St, Springfield, IL 62701');
});

test('people who cannot add places or contacts are refused, guests too', function () {
    Http::fake();
    $this->getJson('/address/check?q=12+Maple+St')->assertUnauthorized();

    $user = createUserWithRole('parent');
    $user->syncRoles([]);
    $user->givePermissionTo('chores.view');
    $this->actingAs($user)->getJson('/address/check?q=12+Maple+St')->assertForbidden();
    Http::assertNothingSent();
});
