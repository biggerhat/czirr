<?php

use App\Models\User;
use App\Services\DailyDigestService;
use App\Services\WeatherService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

function openMeteoForecast(): array
{
    return [
        'current' => ['temperature_2m' => 54.4, 'weather_code' => 2],
        'daily' => [
            'time' => ['2027-01-04', '2027-01-05', '2027-01-06'],
            'weather_code' => [61, 0, 95],
            'temperature_2m_max' => [48.6, 55, 60],
            'temperature_2m_min' => [35.2, 38, 41],
            'precipitation_probability_max' => [70, 5, 90],
        ],
    ];
}

function setLocation(User $owner, string $unit = 'f'): void
{
    $owner->forceFill(['weather_location' => 'Austin, Texas, US', 'weather_lat' => 30.27, 'weather_lon' => -97.74, 'weather_unit' => $unit])->save();
}

beforeEach(function () {
    Cache::flush();
    // Forecasts also look for a nearby tide station: answer "none" so no test reaches the real service.
    Http::fake(['api.tidesandcurrents.noaa.gov/*' => Http::response(['stations' => []])]);
});

function openMeteoCalls(): int
{
    return Http::recorded(fn ($request) => str_contains($request->url(), 'open-meteo'))->count();
}

test('with no location nothing is fetched', function () {
    Http::fake();
    $user = createAdminUser();

    $this->actingAs($user)->getJson('/weather')->assertOk()->assertJson(['configured' => false, 'forecast' => null]);
    Http::assertNothingSent();
});

test('the forecast is read from Open-Meteo, rounded and cached', function () {
    Http::fake(['api.open-meteo.com/*' => Http::response(openMeteoForecast())]);
    $user = createAdminUser();
    setLocation($user);

    $json = $this->actingAs($user)->getJson('/weather')->assertOk()->json();
    expect($json['configured'])->toBeTrue()
        ->and($json['forecast']['location'])->toBe('Austin, Texas, US')
        ->and($json['forecast']['current'])->toBe(['temp' => 54, 'label' => 'Partly cloudy', 'icon' => 'cloud-sun'])
        ->and($json['forecast']['days'][0])->toBe(['date' => '2027-01-04', 'label' => 'Light rain', 'icon' => 'cloud-rain', 'high' => 49, 'low' => 35, 'rain' => 70])
        ->and($json['forecast']['days'][2]['icon'])->toBe('cloud-lightning');

    $this->getJson('/weather')->assertOk();
    expect(openMeteoCalls())->toBe(1);
    Http::assertSent(fn ($r) => str_contains($r->url(), 'open-meteo') && $r['latitude'] == 30.27 && $r['temperature_unit'] === 'fahrenheit' && ! str_contains($r->url(), 'email'));
});

test('a family member reads the family forecast, and celsius is requested when chosen', function () {
    Http::fake(['api.open-meteo.com/*' => Http::response(openMeteoForecast())]);
    $child = createUserWithRole('child');
    setLocation($child->familyOwner(), 'c');

    $this->actingAs($child)->getJson('/weather')->assertOk()->assertJsonPath('forecast.unit', 'c');
    Http::assertSent(fn ($r) => str_contains($r->url(), 'open-meteo') && $r['temperature_unit'] === 'celsius');
});

test('when the service is down the forecast is null and it is not retried on every request', function () {
    Http::fake(['api.open-meteo.com/*' => Http::response('down', 503)]);
    $user = createAdminUser();
    setLocation($user);

    $this->actingAs($user)->getJson('/weather')->assertOk()->assertJsonPath('forecast', null)->assertJsonPath('configured', true);
    $this->getJson('/weather')->assertOk();
    expect(openMeteoCalls())->toBe(1); // the failure is remembered for a few minutes
});

test('only people who can edit the family choose the location', function () {
    Http::fake(['geocoding-api.open-meteo.com/*' => Http::response(['results' => [
        ['name' => 'Austin', 'admin1' => 'Texas', 'country_code' => 'US', 'latitude' => 30.2672, 'longitude' => -97.7431],
    ]])]);
    $admin = createAdminUser();

    $this->actingAs($admin)->getJson('/weather/search?q=Austin')->assertOk()->assertJsonPath('results.0', ['name' => 'Austin, Texas, US', 'lat' => 30.27, 'lon' => -97.74]);

    $this->putJson('/weather', ['location' => 'Austin, Texas, US', 'lat' => 30.2672, 'lon' => -97.7431, 'unit' => 'f'])->assertOk();
    expect($admin->fresh())->weather_lat->toEqual(30.27)->weather_location->toBe('Austin, Texas, US');

    $this->putJson('/weather', ['location' => 'x', 'lat' => 120, 'lon' => 0, 'unit' => 'f'])->assertStatus(422);
    $this->putJson('/weather', ['location' => 'x', 'lat' => 1, 'lon' => 0, 'unit' => 'k'])->assertStatus(422);

    $child = createUserWithRole('child');
    $this->actingAs($child)->getJson('/weather/search?q=Austin')->assertForbidden();
    $this->putJson('/weather', ['location' => 'Elsewhere', 'lat' => 1, 'lon' => 1, 'unit' => 'f'])->assertForbidden();
    $this->deleteJson('/weather')->assertForbidden();

    $this->actingAs($admin)->deleteJson('/weather')->assertOk();
    expect($admin->fresh()->weather_lat)->toBeNull();
});

test('forDate picks a day and the digest line mentions rain only when it is likely', function () {
    Http::fake(['api.open-meteo.com/*' => Http::response(openMeteoForecast())]);
    $user = createAdminUser();
    setLocation($user);
    $svc = app(WeatherService::class);

    expect($svc->forDate($user, '2027-01-05')['label'])->toBe('Clear')->and($svc->forDate($user, '2030-01-01'))->toBeNull();
    expect($svc->todayLine($user))->toStartWith('Light rain, 49°/35° — 70% chance of rain · sunset ');
});

test('weather never makes an otherwise empty digest worth sending', function () {
    Http::fake(['api.open-meteo.com/*' => Http::response(openMeteoForecast())]);
    $user = createAdminUser();
    setLocation($user);

    $digest = app(DailyDigestService::class)->build($user);
    expect($digest['weather'])->not->toBeNull()
        ->and(app(DailyDigestService::class)->isEmpty(['date' => 'x', 'weather' => 'Sunny', 'events' => []]))->toBeTrue();
});

test('the dashboard offers the location picker to people who can set it', function () {
    $admin = createAdminUser();
    $this->actingAs($admin)->get('/dashboard')->assertInertia(fn ($p) => $p->where('canSetWeather', true)->where('weatherConfigured', false));

    $child = createUserWithRole('child');
    $this->actingAs($child)->get('/dashboard')->assertRedirect('/my-day');
});
