<?php

namespace App\Services;

/**
 * CDC 2000 growth-chart reference (public domain LMS tables in resources/growth-data).
 *
 * Birth–2 y uses the infant tables (length, weight, head circumference); 2–20 y
 * uses stature, weight and BMI for age. Each row gives the LMS parameters and a
 * handful of ready-made percentiles; values between rows are interpolated
 * linearly, and a measurement's percentile comes from its z-score:
 * z = ((x / M)^L − 1) / (L·S)  (or ln(x / M) / S when L = 0).
 *
 * This is a screening reference, not a diagnosis.
 */
class GrowthReference
{
    public const METRICS = ['height', 'weight', 'bmi', 'head'];

    /** Ages (months) where the infant tables hand over to the 2–20 y tables. */
    private const HANDOVER = 24;

    /** Last age (months) the 2–20 y tables cover. */
    public const MAX_AGE_MONTHS = 240;

    private const PERCENTILES = ['P3', 'P10', 'P25', 'P50', 'P75', 'P90', 'P97'];

    /** metric => [infant file, child file] (null = not covered by that range). */
    private const FILES = [
        'height' => ['lenageinf', 'statage'],
        'weight' => ['wtageinf', 'wtage'],
        'bmi' => [null, 'bmiagerev'],
        'head' => ['hcageinf', null],
    ];

    /** @var array<string, array<int, list<array<string, float>>>> */
    private static array $cache = [];

    public static function sexCode(?string $sex): ?int
    {
        return match ($sex) {
            'male' => 1,
            'female' => 2,
            default => null,
        };
    }

    /** Age in months from birth to a date (fractional). */
    public static function ageMonths(\DateTimeInterface $birth, \DateTimeInterface $on): float
    {
        $days = (int) \Carbon\Carbon::parse($birth)->startOfDay()->diffInDays(\Carbon\Carbon::parse($on)->startOfDay(), false);

        return $days / 30.4375;
    }

    /** Whether the reference has anything to say about this metric at this age. */
    public function covers(string $metric, float $ageMonths): bool
    {
        return $this->interpolate($metric, 1, $ageMonths) !== null;
    }

    /** @return array{pct: float, median: float}|null */
    public function compare(string $metric, string $sex, float $ageMonths, float $value): ?array
    {
        $code = self::sexCode($sex);
        $row = $code ? $this->interpolate($metric, $code, $ageMonths) : null;
        if ($row === null || $value <= 0) {
            return null;
        }

        $z = $row['L'] == 0.0
            ? log($value / $row['M']) / $row['S']
            : (($value / $row['M']) ** $row['L'] - 1) / ($row['L'] * $row['S']);

        $pct = self::normalCdf($z) * 100;

        return ['pct' => round(min(99.9, max(0.1, $pct)), 1), 'median' => round($row['P50'], 2)];
    }

    /**
     * Reference curves sampled monthly, for charting.
     *
     * @return list<array{age: int, p3: float, p10: float, p25: float, p50: float, p75: float, p90: float, p97: float}>
     */
    public function curve(string $metric, string $sex): array
    {
        $code = self::sexCode($sex);
        if (! $code) {
            return [];
        }

        $out = [];
        for ($m = 0; $m <= self::MAX_AGE_MONTHS; $m++) {
            $row = $this->interpolate($metric, $code, (float) $m);
            if ($row === null) {
                continue;
            }
            $point = ['age' => $m];
            foreach (self::PERCENTILES as $p) {
                $point[strtolower($p)] = round($row[$p], 2);
            }
            $out[] = $point;
        }

        return $out;
    }

    /** @return array<string, float>|null */
    private function interpolate(string $metric, int $sex, float $age): ?array
    {
        if ($age < 0 || $age > self::MAX_AGE_MONTHS) {
            return null;
        }

        [$infant, $child] = self::FILES[$metric] ?? [null, null];
        $file = $age < self::HANDOVER ? $infant : $child;
        if ($file === null) {
            // Head circumference runs on to 36 months in the infant table.
            if ($metric === 'head' && $age <= 36) {
                $file = $infant;
            } else {
                return null;
            }
        }

        $rows = $this->rows($file, $sex);
        if ($rows === []) {
            return null;
        }

        $first = $rows[0];
        $last = $rows[count($rows) - 1];
        if ($age < $first['age'] || $age > $last['age']) {
            return null;
        }

        // Rows are sorted by age; find the bracketing pair.
        $lo = 0;
        $hi = count($rows) - 1;
        while ($hi - $lo > 1) {
            $mid = intdiv($lo + $hi, 2);
            if ($rows[$mid]['age'] <= $age) {
                $lo = $mid;
            } else {
                $hi = $mid;
            }
        }

        $a = $rows[$lo];
        $b = $rows[$hi];
        $t = $b['age'] === $a['age'] ? 0.0 : ($age - $a['age']) / ($b['age'] - $a['age']);
        $t = min(1.0, max(0.0, $t));

        $out = [];
        foreach ($a as $key => $va) {
            $out[$key] = $va + ($b[$key] - $va) * $t;
        }

        return $out;
    }

    /** @return list<array<string, float>> */
    private function rows(string $file, int $sex): array
    {
        if (! isset(self::$cache[$file])) {
            self::$cache[$file] = [1 => [], 2 => []];
            $handle = fopen(resource_path("growth-data/$file.csv"), 'r');
            $header = $handle ? fgetcsv($handle, null, ',', '"', '') : false;
            if ($handle && $header) {
                $header = array_map(fn ($h) => trim((string) $h), $header);
                while (($line = fgetcsv($handle, null, ',', '"', '')) !== false) {
                    if (count($line) !== count($header)) {
                        continue;
                    }
                    $row = array_combine($header, array_map('floatval', $line));
                    $row['age'] = $row['Agemos'];
                    $s = (int) $row['Sex'];
                    unset($row['Agemos'], $row['Sex']);
                    self::$cache[$file][$s][] = $row;
                }
                fclose($handle);
            }
            foreach ([1, 2] as $s) {
                usort(self::$cache[$file][$s], fn ($x, $y) => $x['age'] <=> $y['age']);
            }
        }

        return self::$cache[$file][$sex];
    }

    /** Standard normal CDF (Abramowitz & Stegun 7.1.26, error < 1.5e-7). */
    private static function normalCdf(float $z): float
    {
        $x = abs($z) / M_SQRT2;
        $t = 1.0 / (1.0 + 0.3275911 * $x);
        $poly = ((((1.061405429 * $t - 1.453152027) * $t) + 1.421413741) * $t - 0.284496736) * $t + 0.254829592;
        $erf = 1 - $poly * $t * exp(-$x * $x);

        return 0.5 * (1 + ($z < 0 ? -$erf : $erf));
    }
}
