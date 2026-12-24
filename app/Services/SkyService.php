<?php

namespace App\Services;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Daylight, the moon and (for coastal families) tides for the family's weather location.
 *
 * Sunrise, sunset and the moon's phase are plain astronomy, worked out here: no service, nothing sent anywhere,
 * nothing that can be down. Tides can't be calculated, so they come from NOAA's free CO-OPS service (US coast,
 * no key, fixed hosts, generic user agent; only a station id/date or the rounded coordinates the weather card
 * already uses are sent). Inland or outside the US there is simply no tide line, and an outage is never cached.
 */
class SkyService
{
    private const STATIONS = 'https://api.tidesandcurrents.noaa.gov/mdapi/prod/webapi/stations.json';

    private const PREDICTIONS = 'https://api.tidesandcurrents.noaa.gov/api/prod/datagetter';

    /** A station further than this from the weather location isn't "your" tide. */
    private const MAX_KM = 60;

    private const SYNODIC = 29.530588853;

    /** @return array{sun: array|null, moon: array, tides: array|null}|null null when the family has no weather location */
    public function forUser(User $user, bool $withTides = true): ?array
    {
        $owner = $user->familyOwner();
        if (! WeatherService::isConfigured($owner)) {
            return null;
        }
        $lat = round((float) $owner->weather_lat, 2);
        $lon = round((float) $owner->weather_lon, 2);
        $tz = $user->timezone ?: 'UTC';
        $day = $user->localNow()->startOfDay();

        $sun = $this->sun($lat, $lon, $day, $tz);
        $yesterday = $this->sun($lat, $lon, $day->copy()->subDay(), $tz);
        // How much longer (+) or shorter (-) today is than yesterday, in seconds.
        $sun['change_sec'] = $sun['secs'] !== null && $yesterday['secs'] !== null ? $sun['secs'] - $yesterday['secs'] : null;

        return [
            'sun' => $sun,
            // Seen from the southern hemisphere the lit side is the other way round.
            'moon' => $this->moon($day) + ['flip' => $lat < 0],
            'tides' => $withTides ? $this->tides($lat, $lon, $day, $owner->weather_unit === 'c' ? 'c' : 'f') : null,
        ];
    }

    /**
     * Sunrise and sunset (the "sunrise equation"), shown in the viewer's timezone.
     *
     * @return array{rise: string|null, set: string|null, rise_min: int|null, set_min: int|null, day: string|null, secs: int|null, note: string|null}
     */
    public function sun(float $lat, float $lon, Carbon $day, string $tz): array
    {
        $noon = Carbon::create($day->year, $day->month, $day->day, 12, 0, 0, $tz);
        $jd = $noon->getTimestamp() / 86400 + 2440587.5;
        $n = ceil($jd - 2451545.0 + 0.0008);
        $jStar = $n - $lon / 360;
        $m = fmod(357.5291 + 0.98560028 * $jStar, 360);
        $mr = deg2rad($m);
        $c = 1.9148 * sin($mr) + 0.02 * sin(2 * $mr) + 0.0003 * sin(3 * $mr);
        $lambda = fmod($m + $c + 180 + 102.9372, 360);
        $lr = deg2rad($lambda);
        $transit = 2451545.0 + $jStar + 0.0053 * sin($mr) - 0.0069 * sin(2 * $lr);
        $sinDec = sin($lr) * sin(deg2rad(23.4397));
        $dec = asin($sinDec);
        $phi = deg2rad($lat);
        $cosH = (sin(deg2rad(-0.833)) - sin($phi) * $sinDec) / (cos($phi) * cos($dec));

        if ($cosH > 1) {
            return ['rise' => null, 'set' => null, 'rise_min' => null, 'set_min' => null, 'day' => null, 'secs' => 0, 'note' => 'The sun stays down today'];
        }
        if ($cosH < -1) {
            return ['rise' => null, 'set' => null, 'rise_min' => null, 'set_min' => null, 'day' => null, 'secs' => 86400, 'note' => 'The sun stays up all day'];
        }
        $h = rad2deg(acos($cosH));
        $at = fn (float $j) => Carbon::createFromTimestampUTC((int) round(($j - 2440587.5) * 86400))->setTimezone($tz);
        $rise = $at($transit - $h / 360);
        $set = $at($transit + $h / 360);
        $mins = (int) round($h / 360 * 2 * 1440);

        return [
            'rise' => $rise->format('g:i A'),
            'set' => $set->format('g:i A'),
            'rise_min' => $rise->hour * 60 + $rise->minute,
            'set_min' => $set->hour * 60 + $set->minute,
            'day' => intdiv($mins, 60).'h '.($mins % 60).'m',
            'secs' => (int) round($h / 360 * 2 * 86400),
            'note' => null,
        ];
    }

    /** @return array{name: string, illumination: int, next_full: string, next_new: string} */
    public function moon(Carbon $day): array
    {
        $f = $this->phase($day);

        $next = function (float $target) use ($day): array {
            $best = $day->copy();
            $bestDist = 1.0;
            for ($i = 0; $i <= 31; $i++) {
                $d = $day->copy()->addDays($i);
                $p = $this->phase($d);
                $dist = abs($p - $target);
                $dist = min($dist, 1 - $dist);
                if ($dist < $bestDist) {
                    $bestDist = $dist;
                    $best = $d;
                }
                // The first day we are past the nearest approach is enough once we have gone close and moved away.
                if ($bestDist < 0.02 && $dist > $bestDist + 0.02) {
                    break;
                }
            }

            return [$best->format('M j'), (int) $day->diffInDays($best)];
        };
        [$full, $fullIn] = $next(0.5);
        [$new, $newIn] = $next(0.0);

        return [
            'name' => $this->phaseName($f),
            'phase' => round($f, 4),
            'illumination' => (int) round((1 - cos(2 * M_PI * $f)) / 2 * 100),
            'next_full' => $full,
            'next_full_in' => $fullIn,
            'next_new' => $new,
            'next_new_in' => $newIn,
        ];
    }

    /**
     * Today's high and low tides at the NOAA station nearest the weather location.
     *
     * @return array{station: string, unit: string, events: list<array{type: string, time: string, height: string, minute: int, value: float}>}|null
     */
    public function tides(float $lat, float $lon, Carbon $day, string $unit): ?array
    {
        $station = $this->station($lat, $lon);
        if ($station === null) {
            return null;
        }
        $date = $day->format('Ymd');
        $key = "tides:{$station['id']}:{$date}:{$unit}";
        $hit = Cache::get($key);
        if ($hit !== null) {
            return $hit ?: null;
        }

        try {
            $r = Http::timeout(6)->acceptJson()->withUserAgent('FamilyApp/1.0')->get(self::PREDICTIONS, [
                'product' => 'predictions', 'station' => $station['id'], 'begin_date' => $date, 'end_date' => $date,
                'datum' => 'MLLW', 'time_zone' => 'lst_ldt', 'units' => $unit === 'c' ? 'metric' : 'english',
                'format' => 'json', 'interval' => 'hilo',
            ]);
        } catch (Throwable) {
            return null;
        }
        if (! $r->successful()) {
            return null;
        }

        $label = $unit === 'c' ? 'm' : 'ft';
        $events = collect((array) $r->json('predictions', []))->map(function ($p) use ($label) {
            $t = Carbon::parse((string) ($p['t'] ?? ''));

            return [
                'type' => ($p['type'] ?? '') === 'H' ? 'High' : 'Low',
                'time' => $t->format('g:i A'),
                'height' => number_format((float) ($p['v'] ?? 0), 1).' '.$label,
                'minute' => $t->hour * 60 + $t->minute,
                'value' => round((float) ($p['v'] ?? 0), 2),
            ];
        })->take(6)->values()->all();

        $out = $events === [] ? false : ['station' => $station['name'], 'unit' => $label, 'events' => $events];
        Cache::put($key, $out, now()->addHours(12));

        return $out ?: null;
    }

    /** @return array{id: string, name: string}|null the nearest tide-prediction station within range */
    private function station(float $lat, float $lon): ?array
    {
        $key = "tide-station:{$lat}:{$lon}";
        $hit = Cache::get($key);
        if ($hit !== null) {
            return $hit ?: null;
        }

        $all = Cache::get('tide-stations');
        if ($all === null) {
            try {
                $r = Http::timeout(10)->acceptJson()->withUserAgent('FamilyApp/1.0')->get(self::STATIONS, ['type' => 'tidepredictions']);
            } catch (Throwable) {
                return null;
            }
            if (! $r->successful()) {
                return null;
            }
            $all = collect((array) $r->json('stations', []))->map(fn ($s) => [
                (string) ($s['id'] ?? ''), (string) ($s['name'] ?? ''), (float) ($s['lat'] ?? 0), (float) ($s['lng'] ?? 0),
            ])->filter(fn ($s) => $s[0] !== '')->values()->all();
            if ($all === []) {
                return null;
            }
            Cache::put('tide-stations', $all, now()->addDays(30));
        }

        $best = null;
        $bestKm = self::MAX_KM;
        foreach ($all as [$id, $name, $slat, $slon]) {
            $km = $this->km($lat, $lon, $slat, $slon);
            if ($km <= $bestKm) {
                $bestKm = $km;
                $best = ['id' => $id, 'name' => mb_substr($name, 0, 80)];
            }
        }
        Cache::put($key, $best ?? false, now()->addDays(30));

        return $best;
    }

    /** Fraction of the way through the lunar month: 0 = new, 0.5 = full. */
    private function phase(Carbon $day): float
    {
        $noon = Carbon::create($day->year, $day->month, $day->day, 12, 0, 0, 'UTC');
        $jd = $noon->getTimestamp() / 86400 + 2440587.5;
        $f = fmod(($jd - 2451550.1) / self::SYNODIC, 1.0);

        return $f < 0 ? $f + 1 : $f;
    }

    private function phaseName(float $f): string
    {
        return match (true) {
            $f < 0.03 || $f >= 0.97 => 'New moon',
            $f < 0.22 => 'Waxing crescent',
            $f < 0.28 => 'First quarter',
            $f < 0.47 => 'Waxing gibbous',
            $f < 0.53 => 'Full moon',
            $f < 0.72 => 'Waning gibbous',
            $f < 0.78 => 'Last quarter',
            default => 'Waning crescent',
        };
    }

    private function km(float $lat1, float $lon1, float $lat2, float $lon2): float
    {
        $dLat = deg2rad($lat2 - $lat1);
        $dLon = deg2rad($lon2 - $lon1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLon / 2) ** 2;

        return 6371 * 2 * asin(min(1, sqrt($a)));
    }
}
