<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Severe-weather warnings for the family's location from the US National Weather Service (free, no key, fixed
 * host). Only the rounded coordinates the weather card already uses leave the server. It is US-only: elsewhere the
 * service answers 404 and that is simply "no alerts". `refresh()` (scheduler) is the only thing that calls out;
 * `cached()` (Heads up) only reads, so the dashboard never waits on the network.
 */
class WeatherAlerts
{
    private const URL = 'https://api.weather.gov/alerts/active';

    /** @return list<array{id: string, event: string, headline: string, severity: string, expires: string|null}> */
    public function cached(User $owner): array
    {
        if (! WeatherService::isConfigured($owner)) {
            return [];
        }

        return Cache::get($this->key($owner), []);
    }

    /**
     * Ask NWS and remember the answer. A failure keeps whatever we already knew.
     *
     * @return list<array{id: string, event: string, headline: string, severity: string, expires: string|null}>
     */
    public function refresh(User $owner): array
    {
        if (! WeatherService::isConfigured($owner)) {
            return [];
        }
        $lat = round((float) $owner->weather_lat, 2);
        $lon = round((float) $owner->weather_lon, 2);

        try {
            $r = Http::timeout(10)->withHeaders(['Accept' => 'application/geo+json'])->withUserAgent('FamilyApp/1.0')
                ->get(self::URL, ['point' => "{$lat},{$lon}", 'status' => 'actual', 'message_type' => 'alert']);
        } catch (Throwable) {
            return $this->cached($owner);
        }
        if ($r->status() === 404 || $r->status() === 400) { // outside the US (or a point NWS doesn't cover): nothing to say
            Cache::put($this->key($owner), [], now()->addHours(2));

            return [];
        }
        if (! $r->successful()) {
            return $this->cached($owner);
        }

        $list = collect((array) $r->json('features', []))->map(fn ($f) => (array) ($f['properties'] ?? []))
            ->filter(fn ($p) => in_array($p['severity'] ?? '', ['Severe', 'Extreme'], true) && ($p['id'] ?? '') !== '')
            ->map(fn ($p) => [
                'id' => (string) $p['id'],
                'event' => mb_substr((string) ($p['event'] ?? 'Weather alert'), 0, 80),
                'headline' => mb_substr(trim((string) ($p['headline'] ?? $p['event'] ?? 'Weather alert')), 0, 220),
                'severity' => (string) $p['severity'],
                'expires' => isset($p['expires']) ? (string) $p['expires'] : null,
            ])->values()->take(5)->all();

        Cache::put($this->key($owner), $list, now()->addMinutes(45));

        return $list;
    }

    private function key(User $owner): string
    {
        return 'wx-alerts:'.round((float) $owner->weather_lat, 2).':'.round((float) $owner->weather_lon, 2);
    }
}
