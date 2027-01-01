<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/**
 * Book titles from Open Library (free, no key, fixed host, generic user agent). Only the typed title or ISBN is
 * sent. A slow or failing service raises RuntimeException and is never cached.
 */
class BookLookup
{
    private const URL = 'https://openlibrary.org/search.json';

    /**
     * @return list<array{title: string, author: string|null, year: int|null, cover_id: int|null, isbn: string|null}>
     *
     * @throws RuntimeException when Open Library could not be reached
     */
    public function search(string $term): array
    {
        $term = trim(preg_replace('/\s+/', ' ', $term) ?? '');
        if (mb_strlen($term) < 3 || mb_strlen($term) > 80) {
            return [];
        }
        // A bare ISBN (10 or 13 digits, dashes allowed) is looked up as one.
        $digits = preg_replace('/[\s-]/', '', $term) ?? '';
        $q = preg_match('/^\d{9}[\dXx]$|^\d{13}$/', $digits) ? "isbn:{$digits}" : $term;

        $key = 'books2:'.md5(mb_strtolower($q));
        if (($hit = Cache::get($key)) !== null) {
            return $hit;
        }

        try {
            $r = Http::timeout(10)->acceptJson()->withUserAgent('FamilyApp/1.0')
                ->get(self::URL, ['q' => $q, 'limit' => 8, 'fields' => 'title,author_name,first_publish_year,cover_i']);
        } catch (Throwable) {
            throw new RuntimeException('Open Library is unreachable.');
        }
        if (! $r->successful()) {
            throw new RuntimeException('Open Library is unavailable.');
        }

        $seen = [];
        $list = [];
        foreach ((array) $r->json('docs', []) as $d) {
            $title = mb_substr(trim((string) ($d['title'] ?? '')), 0, 150);
            if ($title === '' || isset($seen[mb_strtolower($title)])) {
                continue;
            }
            $seen[mb_strtolower($title)] = true;
            $year = (int) ($d['first_publish_year'] ?? 0);
            $list[] = [
                'title' => $title,
                'author' => ($a = trim((string) (($d['author_name'] ?? [])[0] ?? ''))) !== '' ? mb_substr($a, 0, 80) : null,
                'year' => $year >= 1000 && $year <= 2100 ? $year : null,
                'cover_id' => (int) ($d['cover_i'] ?? 0) ?: null,
                // Known only when the number itself was searched for.
                'isbn' => str_starts_with($q, 'isbn:') ? strtoupper(substr($q, 5)) : null,
            ];
        }
        $list = array_slice($list, 0, 6);
        Cache::put($key, $list, now()->addDays(7));

        return $list;
    }
}
