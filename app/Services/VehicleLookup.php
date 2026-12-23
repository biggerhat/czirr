<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/**
 * Vehicle facts from the US government's free NHTSA services (no key): VIN decoding (vPIC) and safety recalls.
 * Only fixed hosts are called and only a VIN, or a make/model/year, leaves the server, with a generic user agent,
 * so there is no SSRF surface and nothing about the family is sent. A slow or failing service raises
 * RuntimeException and is never cached, so an outage is not remembered as "no such vehicle / no recalls".
 */
class VehicleLookup
{
    private const VPIC = 'https://vpic.nhtsa.dot.gov/api/vehicles/DecodeVinValues/';

    private const RECALLS = 'https://api.nhtsa.gov/recalls/recallsByVehicle';

    /** 17 characters, no I, O or Q. */
    public static function validVin(string $vin): bool
    {
        return (bool) preg_match('/^[A-HJ-NPR-Z0-9]{17}$/', strtoupper($vin));
    }

    /**
     * @return array{vin: string, year: int|null, make: string, model: string|null, trim: string|null, body: string|null, fuel: string|null, engine: string|null}|null null = could not decode that VIN
     *
     * @throws RuntimeException when NHTSA could not be reached
     */
    public function decodeVin(string $vin): ?array
    {
        $vin = strtoupper(trim($vin));
        if (! self::validVin($vin)) {
            return null;
        }
        $key = "vin:{$vin}";
        $hit = Cache::get($key);
        if ($hit !== null) {
            return $hit ?: null;
        }

        $r = $this->get(self::VPIC.$vin, ['format' => 'json']);
        $row = (array) ($r->json('Results.0') ?? []);
        $make = $this->clean($row['Make'] ?? null);
        if ($make === null) {
            Cache::put($key, false, now()->addHour());

            return null;
        }
        $year = (int) ($row['ModelYear'] ?? 0);
        $cyl = $this->clean($row['EngineCylinders'] ?? null);
        $disp = $this->clean($row['DisplacementL'] ?? null);

        $found = [
            'vin' => $vin,
            'year' => $year >= 1900 && $year <= 2100 ? $year : null,
            'make' => $this->title($make),
            'model' => $this->clean($row['Model'] ?? null),
            'trim' => $this->clean($row['Trim'] ?? null),
            'body' => $this->clean($row['BodyClass'] ?? null),
            'fuel' => $this->clean($row['FuelTypePrimary'] ?? null),
            'engine' => $disp !== null ? trim(round((float) $disp, 1).'L'.($cyl ? " {$cyl}-cyl" : '')) : null,
        ];
        Cache::put($key, $found, now()->addDays(30));

        return $found;
    }

    /**
     * Open safety recalls for a make/model/year, newest first.
     *
     * @return list<array{id: string, date: string|null, component: string|null, summary: string|null, consequence: string|null, remedy: string|null, park_outside: bool}>
     *
     * @throws RuntimeException when NHTSA could not be reached
     */
    public function recalls(string $make, string $model, int $year): array
    {
        $make = trim($make);
        $model = trim($model);
        if ($make === '' || $model === '' || $year < 1950 || $year > 2100) {
            return [];
        }
        $key = 'recalls:'.md5(strtolower("{$make}|{$model}|{$year}"));
        $hit = Cache::get($key);
        if ($hit !== null) {
            return $hit;
        }

        $r = $this->get(self::RECALLS, ['make' => $make, 'model' => $model, 'modelYear' => $year]);
        $list = collect((array) $r->json('results', []))->map(fn ($x) => [
            'id' => (string) ($x['NHTSACampaignNumber'] ?? ''),
            'date' => $this->date($x['ReportReceivedDate'] ?? null),
            'component' => $this->clean($x['Component'] ?? null),
            'summary' => $this->clean($x['Summary'] ?? null),
            'consequence' => $this->clean($x['Consequence'] ?? null),
            'remedy' => $this->clean($x['Remedy'] ?? null),
            'park_outside' => (bool) ($x['parkOutSide'] ?? false),
        ])->filter(fn ($x) => $x['id'] !== '')->sortByDesc('date')->values()->take(30)->all();

        Cache::put($key, $list, now()->addDay());

        return $list;
    }

    private function get(string $url, array $query): \Illuminate\Http\Client\Response
    {
        try {
            $r = Http::timeout(10)->acceptJson()->withUserAgent('FamilyApp/1.0')->get($url, $query);
        } catch (Throwable) {
            throw new RuntimeException('NHTSA is unreachable.');
        }
        if (! $r->successful()) {
            throw new RuntimeException('NHTSA is unavailable.');
        }

        return $r;
    }

    private function clean(mixed $v): ?string
    {
        $v = trim((string) $v);

        return $v === '' || strcasecmp($v, 'Not Applicable') === 0 ? null : mb_substr($v, 0, 600);
    }

    private function title(string $s): string
    {
        // vPIC returns makes in capitals ("HONDA"); show "Honda" but leave short acronyms (BMW, GMC) alone.
        return mb_strlen($s) <= 3 ? $s : mb_convert_case($s, MB_CASE_TITLE);
    }

    /** NHTSA dates are dd/mm/yyyy. */
    private function date(mixed $v): ?string
    {
        if (is_string($v) && preg_match('#^(\d{2})/(\d{2})/(\d{4})$#', $v, $m)) {
            return "{$m[3]}-{$m[2]}-{$m[1]}";
        }

        return null;
    }
}
