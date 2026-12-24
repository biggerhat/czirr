<?php

namespace App\Services;

use Illuminate\Http\Client\Pool;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/**
 * Spelling help from two free services (no key, fixed hosts, generic user agent; only the single word is sent):
 * Datamuse to spot a likely typo in a word list, and the Free Dictionary API for a hint ("what does it mean?").
 */
class WordLookup
{
    private const DATAMUSE = 'https://api.datamuse.com/words';

    private const DICTIONARY = 'https://api.dictionaryapi.dev/api/v2/entries/en/';

    /** Letters, apostrophes and hyphens only, 2–30 characters. */
    public static function clean(?string $word): ?string
    {
        $w = mb_strtolower(trim((string) $word));

        return preg_match("/^[a-z][a-z'\\-]{1,29}$/", $w) ? $w : null;
    }

    /**
     * Words that look misspelled and what was probably meant. Words we can't judge (a service hiccup) are left out.
     *
     * @param  list<string>  $words
     * @return array<string, string>
     */
    public function suggestions(array $words): array
    {
        $words = array_values(array_unique(array_filter(array_map([self::class, 'clean'], $words))));
        $out = [];
        $todo = [];
        foreach ($words as $w) {
            $hit = Cache::get("datamuse:{$w}");
            if ($hit === null) {
                $todo[] = $w;
            } elseif ($hit !== '') {
                $out[$w] = $hit;
            }
        }
        if ($todo === []) {
            return $out;
        }

        try {
            $responses = Http::pool(fn (Pool $pool) => array_map(
                fn ($w) => $pool->as($w)->timeout(8)->acceptJson()->withUserAgent('FamilyApp/1.0')->get(self::DATAMUSE, ['sp' => $w, 'max' => 1]),
                $todo,
            ));
        } catch (Throwable) {
            return $out;
        }
        foreach ($todo as $w) {
            $r = $responses[$w] ?? null;
            if (! $r instanceof \Illuminate\Http\Client\Response || ! $r->successful()) {
                continue;
            }
            $top = mb_strtolower((string) ($r->json('0.word') ?? ''));
            $suggest = $top !== '' && $top !== $w ? $top : '';
            Cache::put("datamuse:{$w}", $suggest, now()->addDays(30));
            if ($suggest !== '') {
                $out[$w] = $suggest;
            }
        }

        return $out;
    }

    /**
     * A short meaning and an example for the word, with the word itself hidden so it works as a spelling hint.
     *
     * @return array{part: string|null, meaning: string, example: string|null}|null null = no entry
     *
     * @throws RuntimeException when the dictionary could not be reached
     */
    public function define(string $word): ?array
    {
        $w = self::clean($word);
        if ($w === null) {
            return null;
        }
        $key = "dict:{$w}";
        if (($hit = Cache::get($key)) !== null) {
            return $hit ?: null;
        }

        try {
            $r = Http::timeout(8)->acceptJson()->withUserAgent('FamilyApp/1.0')->get(self::DICTIONARY.rawurlencode($w));
        } catch (Throwable) {
            throw new RuntimeException('The dictionary is unreachable.');
        }
        if ($r->status() === 404) {
            Cache::put($key, false, now()->addDays(7));

            return null;
        }
        if (! $r->successful()) {
            throw new RuntimeException('The dictionary is unavailable.');
        }

        $meaning = (array) ($r->json('0.meanings.0') ?? []);
        $def = (array) ($meaning['definitions'][0] ?? []);
        $text = trim((string) ($def['definition'] ?? ''));
        if ($text === '') {
            Cache::put($key, false, now()->addDays(7));

            return null;
        }
        $hide = fn (string $s) => mb_substr(preg_replace('/'.preg_quote($w, '/').'\w*/iu', '____', $s) ?? $s, 0, 300);
        $example = trim((string) ($def['example'] ?? ''));
        $out = [
            'part' => ($p = trim((string) ($meaning['partOfSpeech'] ?? ''))) !== '' ? mb_substr($p, 0, 30) : null,
            'meaning' => $hide($text),
            'example' => $example !== '' ? $hide($example) : null,
        ];
        Cache::put($key, $out, now()->addDays(30));

        return $out;
    }
}
