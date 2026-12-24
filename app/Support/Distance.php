<?php

namespace App\Support;

/**
 * Straight-line distance between two coordinates and a deliberately rough drive estimate. No routing service is
 * involved: roads are longer than the crow flies (config `distance.road_factor`) and speed comes from a few tiers
 * (config `distance.speeds`), so the page always says "about" and "rough".
 */
class Distance
{
    private const EARTH_MILES = 3958.8;

    public static function miles(float $lat1, float $lon1, float $lat2, float $lon2): float
    {
        $dLat = deg2rad($lat2 - $lat1);
        $dLon = deg2rad($lon2 - $lon1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLon / 2) ** 2;

        return self::EARTH_MILES * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }

    /** @return array{miles: float, minutes: int, walkable: bool} straight-line miles (1 decimal) and a rough drive time */
    public static function between(float $homeLat, float $homeLon, float $lat, float $lon): array
    {
        $straight = self::miles($homeLat, $homeLon, $lat, $lon);
        $road = $straight * (float) config('distance.road_factor', 1.3);

        // Slow in town, quicker on longer trips: each tier is [road miles it covers, mph].
        $left = $road;
        $hours = 0.0;
        foreach ((array) config('distance.speeds', [[10, 25], [50, 40], [PHP_INT_MAX, 55]]) as [$span, $mph]) {
            $take = min($left, (float) $span);
            $hours += $take / max(5.0, (float) $mph);
            $left -= $take;
            if ($left <= 0) {
                break;
            }
        }

        return ['miles' => round($straight, 1), 'minutes' => (int) max(1, round($hours * 60)), 'walkable' => $straight < 0.5];
    }
}
