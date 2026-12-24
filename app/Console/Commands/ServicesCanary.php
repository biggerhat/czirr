<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\AddressLookup;
use App\Services\BookLookup;
use App\Services\DrugLookup;
use App\Services\HolidayService;
use App\Services\NatureService;
use App\Services\ProductLookup;
use App\Services\TriviaService;
use App\Services\VehicleLookup;
use App\Services\WeatherService;
use App\Services\WordLookup;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/**
 * Calls every outside service the app depends on, for real, with a harmless known question, through the same
 * service classes the app uses (so a changed answer shape fails here, not in a family's browser). Nothing is
 * stored or cached (array cache), nothing family-specific is sent, and nothing is pushed. Run weekly by the
 * `services-canary` workflow; exits non-zero when any service fails.
 */
class ServicesCanary extends Command
{
    protected $signature = 'services:canary {--only= : Run only checks whose name contains this text}';

    protected $description = 'Ask each outside service a known question and report any that changed or went away';

    public function handle(): int
    {
        config(['cache.default' => 'array']); // never read a remembered answer, never write one

        $place = $this->place();
        $coast = $this->place(38.98, -76.48);

        /** @var array<string, callable(): string> $checks each returns what it saw, or throws */
        $checks = [
            'RxNorm (medicine names)' => fn () => $this->need(app(DrugLookup::class)->suggest('lisinopril'), 'no suggestions for lisinopril'),
            'MedlinePlus (about a medicine)' => function () {
                $a = app(DrugLookup::class)->about('lisinopril');
                if (! $a || ! str_starts_with($a['url'], 'https://medlineplus.gov/')) {
                    throw new RuntimeException('no MedlinePlus page for lisinopril');
                }

                return $a['title'];
            },
            'openFDA (drug recalls)' => fn () => count(app(DrugLookup::class)->recalls('ibuprofen')).' recalls (none is fine)',
            'iNaturalist (nature bingo)' => fn () => $this->need(app(NatureService::class)->species($place, 'birds', 5), 'no birds near Washington in May'),
            'Datamuse (spelling check)' => function () {
                $s = app(WordLookup::class)->suggestions(['definately']);
                if (($s['definately'] ?? null) === null) {
                    throw new RuntimeException('no suggestion for "definately"');
                }

                return 'definately → '.$s['definately'];
            },
            'Free Dictionary (spelling hints)' => function () {
                $d = app(WordLookup::class)->define('apple');
                if (! $d) {
                    throw new RuntimeException('no definition for "apple"');
                }

                return 'ok';
            },
            'Open Library (books)' => fn () => $this->need(app(BookLookup::class)->search("Charlotte's Web"), 'no books found'),
            'Open Trivia DB' => fn () => $this->need(app(TriviaService::class)->questions(1, null, null), 'no questions'),
            'NHTSA vPIC (VIN decode)' => function () {
                $v = app(VehicleLookup::class)->decodeVin('1HGCM82633A004352');
                if (! $v || empty($v['make'])) {
                    throw new RuntimeException('VIN not decoded');
                }

                return (string) $v['make'];
            },
            'NHTSA (vehicle recalls)' => fn () => count(app(VehicleLookup::class)->recalls('Honda', 'Accord', 2003)).' campaigns',
            'Nager.Date (holidays)' => fn () => $this->need(app(HolidayService::class)->year('US', (int) now()->year), 'no US holidays'),
            'Open-Meteo (place search)' => fn () => $this->need(app(WeatherService::class)->search('Washington'), 'no places found'),
            'Open-Meteo (forecast)' => function () use ($place) {
                $f = app(WeatherService::class)->forecast($place);
                if (! $f || count($f['days']) < 5) {
                    throw new RuntimeException('no forecast days');
                }

                return count($f['days']).' days';
            },
            'NOAA CO-OPS (tides)' => function () use ($coast) {
                $t = app(\App\Services\SkyService::class)->tides((float) $coast->weather_lat, (float) $coast->weather_lon, Carbon::parse(now()->toDateTimeString()), 'f');
                if (! $t || empty($t['events'])) {
                    throw new RuntimeException('no tide events near Annapolis');
                }

                return $t['station'];
            },
            'NWS (weather warnings)' => function () {
                // Same call WeatherAlerts::refresh makes; asked directly because refresh() hides failures.
                $r = Http::timeout(10)->withHeaders(['Accept' => 'application/geo+json'])->withUserAgent('FamilyApp/1.0')
                    ->get('https://api.weather.gov/alerts/active', ['point' => '38.9,-77.04', 'status' => 'actual', 'message_type' => 'alert']);
                if (! $r->successful() || ! is_array($r->json('features'))) {
                    throw new RuntimeException('HTTP '.$r->status());
                }

                return count($r->json('features')).' active (none is fine)';
            },
            'Census Geocoder (address check)' => function () {
                $m = app(AddressLookup::class)->check('4600 Silver Hill Rd, Washington, DC 20233');
                if ($m === []) {
                    throw new RuntimeException('no match for a known address');
                }

                return $m[0]['formatted'];
            },
            'Open Food Facts (barcode)' => function () {
                $p = app(ProductLookup::class)->find('3017620422003');
                if (! $p) {
                    throw new RuntimeException('known barcode not found');
                }

                return $p['name'];
            },
        ];

        $only = (string) $this->option('only');
        $rows = [];
        $failed = 0;
        foreach ($checks as $name => $check) {
            if ($only !== '' && stripos($name, $only) === false) {
                continue;
            }
            [$ok, $note] = $this->attempt($check);
            $failed += $ok ? 0 : 1;
            $rows[] = [$ok ? 'ok' : 'FAIL', $name, $note];
        }

        $this->table(['', 'Service', 'Saw'], $rows);
        $this->line($failed === 0 ? 'All services answered as expected.' : "{$failed} service(s) failed.");

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }

    /** One retry after a pause: a single blip is not a changed service. */
    private function attempt(callable $check): array
    {
        for ($try = 1; $try <= 2; $try++) {
            try {
                return [true, mb_substr((string) $check(), 0, 70)];
            } catch (Throwable $e) {
                $why = mb_substr($e->getMessage(), 0, 120);
                if ($try === 1) {
                    sleep((int) config('canary.pause', 6)); // also keeps Open Trivia DB under its one-request-per-five-seconds rule
                }
            }
        }

        return [false, $why];
    }

    /** @param array<int|string, mixed> $list */
    private function need(array $list, string $message): string
    {
        if ($list === []) {
            throw new RuntimeException($message);
        }

        return count($list).' results';
    }

    /** A throwaway, never-saved person with a saved weather location (the services only read it). */
    private function place(float $lat = 38.9, float $lon = -77.04): User
    {
        // familyOwner() would query the database; this person is their own family.
        $u = new class extends User
        {
            public function familyOwner(): User
            {
                return $this;
            }
        };
        $u->forceFill(['id' => 999999999, 'weather_lat' => $lat, 'weather_lon' => $lon, 'weather_unit' => 'f', 'weather_location' => 'Canary', 'timezone' => 'UTC']);

        return $u;
    }
}
