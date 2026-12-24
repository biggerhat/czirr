<?php

use Illuminate\Support\Facades\Http;

beforeEach(fn () => config(['canary.pause' => 0]));

test('the canary reports a service that stopped answering and exits non-zero', function () {
    Http::fake(['*' => Http::response('', 503)]);

    $this->artisan('services:canary', ['--only' => 'Census'])
        ->expectsOutputToContain('FAIL')
        ->expectsOutputToContain('1 service(s) failed.')
        ->assertFailed();
});

test('the canary passes when the service answers as the app expects', function () {
    Http::fake(['geocoding.geo.census.gov/*' => Http::response(['result' => ['addressMatches' => [[
        'matchedAddress' => '4600 SILVER HILL RD, WASHINGTON, DC, 20233',
        'addressComponents' => ['city' => 'WASHINGTON', 'state' => 'DC', 'zip' => '20233'],
    ]]]])]);

    $this->artisan('services:canary', ['--only' => 'Census'])
        ->expectsOutputToContain('All services answered as expected.')
        ->assertSuccessful();
});
