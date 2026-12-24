<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/**
 * Standardises a typed US address with the US Census Geocoder (free government service, no key, fixed host).
 * Only the address the person typed leaves the server, and only when they press "Check address"; nothing about the
 * family is sent, the user agent is generic, and the answer is a suggestion the person accepts or ignores.
 */
class AddressLookup
{
    private const URL = 'https://geocoding.geo.census.gov/geocoder/locations/onelineaddress';

    /**
     * @return list<array{formatted: string, line1: string, city: string, state: string, zip: string, lat: float|null, lon: float|null}> empty = no match
     *
     * @throws RuntimeException when the Census service could not be reached: not the same as "no match"
     */
    public function check(string $address): array
    {
        $address = trim(preg_replace('/\s+/', ' ', $address) ?? '');
        if (mb_strlen($address) < 5 || mb_strlen($address) > 200) {
            return [];
        }

        $key = 'address2:'.sha1(mb_strtolower($address)); // hashed: a typed address is never a cache key
        $hit = Cache::get($key);
        if ($hit !== null) {
            return $hit;
        }

        try {
            $r = Http::timeout(12)->acceptJson()->withUserAgent('FamilyApp/1.0')
                ->get(self::URL, ['address' => $address, 'benchmark' => 'Public_AR_Current', 'format' => 'json']);
        } catch (Throwable) {
            throw new RuntimeException('The address service is unreachable.'); // a network blip is not cached
        }

        // An unreadable answer is an outage and must not be remembered as "no match".
        if (! $r->successful() || ! is_array($r->json('result.addressMatches'))) {
            throw new RuntimeException('The address service is unavailable.');
        }

        $found = [];
        foreach (array_slice((array) $r->json('result.addressMatches'), 0, 3) as $m) {
            $line1 = $this->tidy(trim(explode(',', (string) ($m['matchedAddress'] ?? ''))[0]));
            $c = (array) ($m['addressComponents'] ?? []);
            $city = $this->tidy((string) ($c['city'] ?? ''));
            $state = strtoupper(substr(preg_replace('/[^A-Za-z]/', '', (string) ($c['state'] ?? '')) ?? '', 0, 2));
            $zip = preg_replace('/[^0-9-]/', '', (string) ($c['zip'] ?? '')) ?? '';

            if ($line1 === '' || $city === '' || $state === '') {
                continue;
            }
            // Census: x = longitude, y = latitude. Only kept when both are real numbers on Earth.
            $lon = is_numeric($m['coordinates']['x'] ?? null) ? round((float) $m['coordinates']['x'], 6) : null;
            $lat = is_numeric($m['coordinates']['y'] ?? null) ? round((float) $m['coordinates']['y'], 6) : null;
            if ($lat === null || $lon === null || abs($lat) > 90 || abs($lon) > 180) {
                $lat = $lon = null;
            }

            $found[] = [
                'formatted' => "{$line1}, {$city}, {$state}".($zip !== '' ? " {$zip}" : ''),
                'line1' => mb_substr($line1, 0, 255),
                'city' => mb_substr($city, 0, 255),
                'state' => $state,
                'zip' => mb_substr($zip, 0, 20),
                'lat' => $lat,
                'lon' => $lon,
            ];
        }

        Cache::put($key, $found, $found ? now()->addDays(7) : now()->addHour());

        return $found;
    }

    /** The Census answers in capitals ("12 MAPLE ST"); make it read like an address again. */
    private function tidy(string $text): string
    {
        $words = preg_split('/\s+/', trim($text), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return implode(' ', array_map(function (string $w) {
            if (preg_match('/^\d+(ST|ND|RD|TH)$/i', $w)) {
                return strtolower($w);
            }
            if (in_array($w, ['NE', 'NW', 'SE', 'SW', 'PO', 'US', 'FM', 'CR', 'SR', 'RR'], true)) {
                return $w;
            }

            return mb_convert_case($w, MB_CASE_TITLE);
        }, $words));
    }
}
