<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/**
 * "What might we spot near home this month?" from iNaturalist (free, read-only, no key, fixed host, generic user
 * agent): the species with the most research-grade sightings within a few km of the family's weather location in
 * the current month. Only the rounded coordinates the weather card already uses, a group and a month are sent.
 * Rebuilt from an allowlist and cached a day; an outage raises RuntimeException and is never cached.
 */
class NatureService
{
    private const URL = 'https://api.inaturalist.org/v1/observations/species_counts';

    /** key => [label, iNaturalist iconic taxa] */
    public const GROUPS = [
        'birds' => ['Birds', 'Aves'],
        'plants' => ['Plants & trees', 'Plantae'],
        'insects' => ['Insects & bugs', 'Insecta,Arachnida'],
        'mammals' => ['Mammals', 'Mammalia'],
        'reptiles' => ['Reptiles & frogs', 'Reptilia,Amphibia'],
    ];

    private const PHOTO_HOSTS = ['inaturalist-open-data.s3.amazonaws.com', 'static.inaturalist.org'];

    /**
     * @return list<array{id: int, name: string, scientific: string|null, photo: string|null, credit: string|null, count: int}>
     *
     * @throws RuntimeException when iNaturalist could not be reached
     */
    public function species(User $owner, string $group, int $month): array
    {
        if (! isset(self::GROUPS[$group]) || ! WeatherService::isConfigured($owner)) {
            return [];
        }
        $lat = round((float) $owner->weather_lat, 2);
        $lon = round((float) $owner->weather_lon, 2);
        $month = max(1, min(12, $month));
        $key = "nature:{$lat}:{$lon}:{$group}:{$month}";
        if (($hit = Cache::get($key)) !== null) {
            return $hit;
        }

        try {
            $r = Http::timeout(12)->acceptJson()->withUserAgent('FamilyApp/1.0')->get(self::URL, [
                'lat' => $lat, 'lng' => $lon, 'radius' => 10, 'month' => $month,
                'iconic_taxa' => self::GROUPS[$group][1], 'quality_grade' => 'research',
                'per_page' => 60, 'locale' => 'en', 'rank' => 'species',
            ]);
        } catch (Throwable) {
            throw new RuntimeException('iNaturalist is unreachable.');
        }
        if (! $r->successful()) {
            throw new RuntimeException('iNaturalist is unavailable.');
        }

        $list = collect((array) $r->json('results', []))->map(function ($x) {
            $t = (array) ($x['taxon'] ?? []);
            $photo = (string) ($t['default_photo']['medium_url'] ?? '');
            $host = parse_url($photo, PHP_URL_HOST);

            return [
                'id' => (int) ($t['id'] ?? 0),
                'name' => mb_substr(trim((string) ($t['preferred_common_name'] ?? '')), 0, 120),
                'scientific' => ($s = trim((string) ($t['name'] ?? ''))) !== '' ? mb_substr($s, 0, 120) : null,
                'photo' => str_starts_with($photo, 'https://') && in_array($host, self::PHOTO_HOSTS, true) ? mb_substr($photo, 0, 300) : null,
                'credit' => ($c = trim((string) ($t['default_photo']['attribution'] ?? ''))) !== '' ? mb_substr($c, 0, 200) : null,
                'count' => (int) ($x['count'] ?? 0),
            ];
        })->filter(fn ($s) => $s['id'] > 0 && $s['name'] !== '' && $s['photo'] !== null)->unique('name')->take(24)->values()->all();

        Cache::put($key, $list, now()->addDay());

        return $list;
    }
}
