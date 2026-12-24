<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Forecasts from Open-Meteo (free, no key, no account). Only fixed Open-Meteo hosts are called, with a
 * coordinate rounded to ~1 km and a place name the family typed in: nothing about who they are.
 * Failures return null and are remembered briefly so a down service never slows pages down.
 */
class WeatherService
{
    private const FORECAST_URL = 'https://api.open-meteo.com/v1/forecast';

    private const GEOCODE_URL = 'https://geocoding-api.open-meteo.com/v1/search';

    /** @var array<int, array{0: string, 1: string}> WMO weather code => [label, icon] */
    private const CODES = [
        0 => ['Clear', 'sun'],
        1 => ['Mostly clear', 'sun'],
        2 => ['Partly cloudy', 'cloud-sun'],
        3 => ['Cloudy', 'cloud'],
        45 => ['Fog', 'cloud-fog'],
        48 => ['Fog', 'cloud-fog'],
        51 => ['Light drizzle', 'cloud-drizzle'],
        53 => ['Drizzle', 'cloud-drizzle'],
        55 => ['Heavy drizzle', 'cloud-drizzle'],
        56 => ['Freezing drizzle', 'cloud-drizzle'],
        57 => ['Freezing drizzle', 'cloud-drizzle'],
        61 => ['Light rain', 'cloud-rain'],
        63 => ['Rain', 'cloud-rain'],
        65 => ['Heavy rain', 'cloud-rain'],
        66 => ['Freezing rain', 'cloud-rain'],
        67 => ['Freezing rain', 'cloud-rain'],
        71 => ['Light snow', 'snowflake'],
        73 => ['Snow', 'snowflake'],
        75 => ['Heavy snow', 'snowflake'],
        77 => ['Snow grains', 'snowflake'],
        80 => ['Light showers', 'cloud-rain'],
        81 => ['Showers', 'cloud-rain'],
        82 => ['Heavy showers', 'cloud-rain'],
        85 => ['Snow showers', 'snowflake'],
        86 => ['Snow showers', 'snowflake'],
        95 => ['Thunderstorm', 'cloud-lightning'],
        96 => ['Thunderstorm with hail', 'cloud-lightning'],
        99 => ['Thunderstorm with hail', 'cloud-lightning'],
    ];

    /** @return array{0: string, 1: string} */
    public static function describe(int $code): array
    {
        return self::CODES[$code] ?? ['Unknown', 'cloud'];
    }

    public static function isConfigured(User $owner): bool
    {
        return $owner->weather_lat !== null && $owner->weather_lon !== null;
    }

    /**
     * The next 7 days (and right now) for the family's saved location, or null when none is set or the service is down.
     *
     * @return array{location: string, unit: string, current: array{temp: int, label: string, icon: string}, days: list<array{date: string, label: string, icon: string, high: int, low: int, rain: int}>}|null
     */
    public function forecast(User $user, bool $withTides = false): ?array
    {
        $owner = $user->familyOwner();
        if (! self::isConfigured($owner)) {
            return null;
        }

        $lat = round((float) $owner->weather_lat, 2);
        $lon = round((float) $owner->weather_lon, 2);
        $unit = $owner->weather_unit === 'c' ? 'c' : 'f';

        $data = Cache::remember("weather:{$lat}:{$lon}:{$unit}", now()->addMinutes(30), fn () => $this->fetch($lat, $lon, $unit) ?? false);
        if ($data === false) {
            // Retry sooner than the normal 30 minutes after a failure.
            Cache::put("weather:{$lat}:{$lon}:{$unit}", false, now()->addMinutes(5));

            return null;
        }

        return ['location' => (string) $owner->weather_location, 'unit' => $unit] + $data + ['sky' => app(SkyService::class)->forUser($user, $withTides)];
    }

    /** One day of the forecast, or null when the date is outside the 7 days we have. */
    public function forDate(User $user, string $date): ?array
    {
        $forecast = $this->forecast($user);

        return $forecast ? collect($forecast['days'])->firstWhere('date', $date) : null;
    }

    /** @return array{current: array, days: list<array>}|null */
    private function fetch(float $lat, float $lon, string $unit): ?array
    {
        try {
            $r = Http::timeout(5)->acceptJson()->get(self::FORECAST_URL, [
                'latitude' => $lat,
                'longitude' => $lon,
                'current' => 'temperature_2m,weather_code',
                'daily' => 'weather_code,temperature_2m_max,temperature_2m_min,precipitation_probability_max',
                'temperature_unit' => $unit === 'c' ? 'celsius' : 'fahrenheit',
                'timezone' => 'auto',
                'forecast_days' => 7,
            ]);
            if (! $r->successful()) {
                return null;
            }

            $j = $r->json();
            $d = $j['daily'] ?? null;
            if (! $d || ! isset($d['time'], $j['current']['temperature_2m'])) {
                return null;
            }

            $days = [];
            foreach ($d['time'] as $i => $date) {
                [$label, $icon] = self::describe((int) ($d['weather_code'][$i] ?? -1));
                $days[] = [
                    'date' => $date,
                    'label' => $label,
                    'icon' => $icon,
                    'high' => (int) round($d['temperature_2m_max'][$i] ?? 0),
                    'low' => (int) round($d['temperature_2m_min'][$i] ?? 0),
                    'rain' => (int) ($d['precipitation_probability_max'][$i] ?? 0),
                ];
            }
            [$label, $icon] = self::describe((int) ($j['current']['weather_code'] ?? -1));

            return ['current' => ['temp' => (int) round($j['current']['temperature_2m']), 'label' => $label, 'icon' => $icon], 'days' => $days];
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Look a place up by name (for the "set location" box).
     *
     * @return list<array{name: string, lat: float, lon: float}>
     */
    public function search(string $query): array
    {
        try {
            $r = Http::timeout(5)->acceptJson()->get(self::GEOCODE_URL, ['name' => $query, 'count' => 6, 'language' => 'en', 'format' => 'json']);
            if (! $r->successful()) {
                return [];
            }

            return collect($r->json('results') ?? [])->map(fn (array $p) => [
                'name' => collect([$p['name'] ?? null, $p['admin1'] ?? null, $p['country_code'] ?? null])->filter()->unique()->implode(', '),
                'lat' => round((float) $p['latitude'], 2),
                'lon' => round((float) $p['longitude'], 2),
            ])->filter(fn ($p) => $p['name'] !== '')->values()->all();
        } catch (\Throwable) {
            return [];
        }
    }

    /** A one-line summary for the daily digest, e.g. "Partly cloudy, 54°/38° — 60% chance of rain". */
    public function todayLine(User $user): ?string
    {
        $today = $this->forecast($user)['days'][0] ?? null;
        if (! $today) {
            return null;
        }

        $sunset = app(SkyService::class)->forUser($user, withTides: false)['sun']['set'] ?? null;

        return "{$today['label']}, {$today['high']}°/{$today['low']}°".($today['rain'] >= 30 ? " — {$today['rain']}% chance of rain" : '').($sunset ? " · sunset {$sunset}" : '');
    }
}
