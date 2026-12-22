<?php

namespace App\Services;

use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Public holidays from Nager.Date (free, no key). Only a fixed host is called, with a two-letter country
 * code and a year: nothing about the family. A year is cached for 30 days; a failure for 10 minutes, and
 * then the calendar simply shows no holidays (never an error).
 */
class HolidayService
{
    private const URL = 'https://date.nager.at/api/v3/PublicHolidays';

    /** Countries Nager.Date covers that a family is likely to pick (ISO 3166-1 alpha-2). */
    public const COUNTRIES = [
        'AR', 'AT', 'AU', 'BE', 'BR', 'CA', 'CH', 'CL', 'CN', 'CO', 'CZ', 'DE', 'DK', 'ES', 'FI', 'FR',
        'GB', 'GR', 'HK', 'HU', 'IE', 'IT', 'JP', 'KR', 'MX', 'NL', 'NO', 'NZ', 'PL', 'PT', 'RO', 'SE',
        'SG', 'UA', 'US', 'ZA',
    ];

    /**
     * Nationwide public holidays that touch the range, one entry per day and name.
     *
     * @return list<array{date: string, name: string}>
     */
    public function between(string $country, CarbonInterface $from, CarbonInterface $to): array
    {
        if (! in_array($country, self::COUNTRIES, true)) {
            return [];
        }

        $out = [];
        for ($year = $from->year; $year <= $to->year; $year++) {
            foreach ($this->year($country, $year) as $h) {
                if ($h['date'] >= $from->toDateString() && $h['date'] <= $to->toDateString()) {
                    $out[] = $h;
                }
            }
        }

        return $out;
    }

    /** @return list<array{date: string, name: string}> */
    public function year(string $country, int $year): array
    {
        $key = "holidays:{$country}:{$year}";
        if (($hit = Cache::get($key)) !== null) {
            return $hit;
        }

        $list = $this->fetch($country, $year);
        Cache::put($key, $list ?? [], $list === null ? now()->addMinutes(10) : now()->addDays(30));

        return $list ?? [];
    }

    /** @return list<array{date: string, name: string}>|null */
    private function fetch(string $country, int $year): ?array
    {
        try {
            $r = Http::timeout(5)->acceptJson()->get(self::URL."/{$year}/{$country}");
            if (! $r->successful() || ! is_array($r->json())) {
                return null;
            }

            return collect($r->json())
                ->filter(fn ($h) => is_array($h) && ($h['global'] ?? true) !== false && isset($h['date'], $h['name']))
                ->map(fn (array $h) => ['date' => (string) $h['date'], 'name' => (string) ($h['name'] ?? $h['localName'])])
                ->filter(fn ($h) => preg_match('/^\d{4}-\d{2}-\d{2}$/', $h['date']) === 1)
                ->sortBy('date')->values()->all();
        } catch (\Throwable) {
            return null;
        }
    }
}
