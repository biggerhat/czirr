<?php

namespace App\Services;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/**
 * Medicine facts from two free US government services (no key): RxNorm/RxNav (National Library of Medicine) to
 * complete a drug name, and openFDA to find recent drug recalls. Only fixed hosts are called and only a drug name
 * leaves the server (never who takes it or when), with a generic user agent. A slow or failing service raises
 * RuntimeException and is never cached, so an outage is not remembered as "no such drug / no recalls".
 */
class DrugLookup
{
    private const RXNAV = 'https://rxnav.nlm.nih.gov/REST/drugs.json';

    private const FDA = 'https://api.fda.gov/drug/enforcement.json';

    private const RXCUI = 'https://rxnav.nlm.nih.gov/REST/rxcui.json';

    private const MEDLINE = 'https://connect.medlineplus.gov/service';

    /**
     * Drug names matching what was typed, e.g. "Ibuprofen" with the strengths that exist.
     *
     * @return list<array{name: string, strengths: list<string>}>
     *
     * @throws RuntimeException when RxNav could not be reached
     */
    public function suggest(string $term): array
    {
        $term = trim(preg_replace('/\s+/', ' ', $term) ?? '');
        if (mb_strlen($term) < 3 || mb_strlen($term) > 60) {
            return [];
        }
        $key = 'rxnav:'.md5(mb_strtolower($term));
        $hit = Cache::get($key);
        if ($hit !== null) {
            return $hit;
        }

        $r = $this->get(self::RXNAV, ['name' => $term], 'RxNav');
        $groups = (array) $r->json('drugGroup.conceptGroup', []);
        $byName = [];
        foreach ($groups as $g) {
            // SCD = generic clinical drug, SBD = branded; "ibuprofen 200 MG Oral Tablet" / "... [Advil]".
            if (! in_array($g['tty'] ?? '', ['SCD', 'SBD'], true)) {
                continue;
            }
            foreach ((array) ($g['conceptProperties'] ?? []) as $c) {
                [$name, $strength] = $this->split((string) ($c['name'] ?? ''));
                if ($name === '') {
                    continue;
                }
                $k = mb_strtolower($name);
                $byName[$k]['name'] ??= $name;
                if ($strength !== null) {
                    $byName[$k]['strengths'][$strength] = true;
                }
            }
        }
        $list = collect($byName)->map(fn ($x) => [
            'name' => $x['name'],
            'strengths' => array_slice(array_keys($x['strengths'] ?? []), 0, 8),
        ])->values()->take(8)->all();

        Cache::put($key, $list, now()->addDays(7));

        return $list;
    }

    /**
     * FDA drug recalls reported in the last `$days` days whose product text names this drug.
     *
     * @return list<array{id: string, date: string|null, product: string, reason: string, firm: string|null, class: string|null}>
     *
     * @throws RuntimeException when openFDA could not be reached
     */
    public function recalls(string $drug, int $days = 90): array
    {
        $drug = trim(preg_replace('/[^\p{L}\p{N} \-]/u', '', $drug) ?? '');
        if (mb_strlen($drug) < 3) {
            return [];
        }
        $key = 'fda:'.md5(mb_strtolower($drug).$days);
        $hit = Cache::get($key);
        if ($hit !== null) {
            return $hit;
        }

        $from = now()->subDays($days)->format('Ymd');
        $to = now()->format('Ymd');
        $r = $this->get(self::FDA, [
            'search' => "product_description:\"{$drug}\" AND report_date:[{$from} TO {$to}]",
            'limit' => 10,
        ], 'openFDA', allow404: true);

        // openFDA answers 404 when nothing matches: that is a real "no recalls", unlike an outage.
        $rows = $r->status() === 404 ? [] : (array) $r->json('results', []);
        $list = collect($rows)->map(fn ($x) => [
            'id' => (string) ($x['recall_number'] ?? ''),
            'date' => $this->date($x['report_date'] ?? null),
            'product' => mb_substr(trim((string) ($x['product_description'] ?? '')), 0, 200),
            'reason' => mb_substr(trim((string) ($x['reason_for_recall'] ?? '')), 0, 300),
            'firm' => ($f = trim((string) ($x['recalling_firm'] ?? ''))) !== '' ? mb_substr($f, 0, 120) : null,
            'class' => ($c = trim((string) ($x['classification'] ?? ''))) !== '' ? $c : null,
        ])->filter(fn ($x) => $x['id'] !== '')->sortByDesc('date')->values()->all();

        Cache::put($key, $list, now()->addHours(12));

        return $list;
    }

    /**
     * Plain-language information about a medicine from MedlinePlus (US National Library of Medicine): the name is
     * matched to an RxNorm id, which MedlinePlus Connect turns into a patient-friendly page. Only the name (then
     * the id) leaves the server. Cached 30 days.
     *
     * @return array{title: string, summary: string, url: string}|null null = no page for that name
     *
     * @throws RuntimeException when either service could not be reached
     */
    public function about(string $name): ?array
    {
        $name = trim(preg_replace('/\s+/', ' ', $name) ?? '');
        if (mb_strlen($name) < 3 || mb_strlen($name) > 120) {
            return null;
        }
        $key = 'medline:'.md5(mb_strtolower($name));
        $hit = Cache::get($key);
        if ($hit !== null) {
            return $hit ?: null;
        }

        $ids = (array) $this->get(self::RXCUI, ['name' => $name, 'search' => 2], 'RxNav')->json('idGroup.rxnormId', []);
        $rxcui = (string) ($ids[0] ?? '');
        $out = null;
        if (preg_match('/^\d{1,9}$/', $rxcui)) {
            $r = $this->get(self::MEDLINE, [
                'mainSearchCriteria.v.cs' => '2.16.840.1.113883.6.88', 'mainSearchCriteria.v.c' => $rxcui,
                'knowledgeResponseType' => 'application/json',
            ], 'MedlinePlus');
            $entry = (array) ($r->json('feed.entry.0') ?? []);
            $url = (string) ($entry['link'][0]['href'] ?? '');
            $host = parse_url($url, PHP_URL_HOST);
            $summary = trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags((string) ($entry['summary']['_value'] ?? '')))) ?? '');
            if ($summary !== '' && str_starts_with($url, 'https://') && $host === 'medlineplus.gov') {
                $out = [
                    'title' => mb_substr(trim((string) ($entry['title']['_value'] ?? $name)), 0, 120),
                    'summary' => mb_strlen($summary) > 700 ? rtrim(mb_substr($summary, 0, 700)).'…' : $summary,
                    'url' => $url,
                ];
            }
        }
        Cache::put($key, $out ?? false, now()->addDays($out ? 30 : 2));

        return $out;
    }

    /** "ibuprofen 200 MG Oral Tablet [Advil]" → ["Ibuprofen", "200 mg"]. */
    private function split(string $full): array
    {
        $full = trim(preg_replace('/\s*\[[^\]]*\]/', '', $full) ?? '');
        if (! preg_match('/^(.*?)\s+(\d[\d.,]*(?:\s*\/\s*[\d.,]+)?\s*(?:MG|MCG|G|ML|UNT|UNIT|IU|MEQ|%)\b[^ ]*)/i', $full, $m)) {
            return [$this->cap(preg_replace('/\s+(Oral|Topical|Injectable|Ophthalmic|Nasal|Rectal).*$/i', '', $full) ?? ''), null];
        }

        return [$this->cap($m[1]), mb_strtolower(trim($m[2]))];
    }

    private function cap(string $s): string
    {
        $s = trim($s);

        return mb_strtoupper(mb_substr($s, 0, 1)).mb_substr($s, 1);
    }

    private function get(string $url, array $query, string $who, bool $allow404 = false): Response
    {
        try {
            $r = Http::timeout(10)->acceptJson()->withUserAgent('FamilyApp/1.0')->get($url, $query);
        } catch (Throwable) {
            throw new RuntimeException("{$who} is unreachable.");
        }
        if (! $r->successful() && ! ($allow404 && $r->status() === 404)) {
            throw new RuntimeException("{$who} is unavailable.");
        }

        return $r;
    }

    private function date(mixed $v): ?string
    {
        return is_string($v) && preg_match('/^(\d{4})(\d{2})(\d{2})$/', $v, $m) ? "{$m[1]}-{$m[2]}-{$m[3]}" : null;
    }
}
