<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/**
 * Multiple-choice questions from Open Trivia DB (free, no key, fixed host, generic user agent). Only the chosen
 * category / difficulty / amount is sent. The browser never talks to it: answers are shuffled here and the
 * response is rebuilt from an allowlist (text only, URL-decoded, length-capped). Never cached, so a game gets
 * fresh questions; a rate limit or outage raises RuntimeException.
 */
class TriviaService
{
    private const URL = 'https://opentdb.com/api.php';

    /** Open Trivia DB category ids offered in the picker. */
    public const CATEGORIES = [
        9 => 'General knowledge', 17 => 'Science & nature', 22 => 'Geography', 23 => 'History', 27 => 'Animals',
        11 => 'Film', 12 => 'Music', 14 => 'Television', 10 => 'Books', 21 => 'Sports', 25 => 'Art',
        20 => 'Mythology', 19 => 'Maths', 18 => 'Computers', 28 => 'Vehicles', 32 => 'Cartoons',
    ];

    /**
     * @return list<array{question: string, category: string, difficulty: string, answers: list<string>, correct: int}>
     *
     * @throws RuntimeException when no questions could be had
     */
    public function questions(int $amount, ?int $category, ?string $difficulty): array
    {
        $query = ['amount' => max(1, min(20, $amount)), 'type' => 'multiple', 'encode' => 'url3986'];
        if ($category !== null && isset(self::CATEGORIES[$category])) {
            $query['category'] = $category;
        }
        if (in_array($difficulty, ['easy', 'medium', 'hard'], true)) {
            $query['difficulty'] = $difficulty;
        }

        try {
            $r = Http::timeout(10)->acceptJson()->withUserAgent('FamilyApp/1.0')->get(self::URL, $query);
        } catch (Throwable) {
            throw new RuntimeException('Open Trivia DB is unreachable.');
        }
        // 429 / response_code 5 = asked again too soon (one request per five seconds); 1 = not enough questions.
        if (! $r->successful() || (int) $r->json('response_code', -1) !== 0) {
            throw new RuntimeException('No questions available.');
        }

        $out = [];
        foreach ((array) $r->json('results', []) as $q) {
            $text = $this->text($q['question'] ?? '');
            $right = $this->text($q['correct_answer'] ?? '');
            $wrong = array_values(array_filter(array_map(fn ($a) => $this->text($a), (array) ($q['incorrect_answers'] ?? []))));
            if ($text === '' || $right === '' || count($wrong) < 2) {
                continue;
            }
            $answers = array_slice($wrong, 0, 3);
            $answers[] = $right;
            shuffle($answers);

            $out[] = [
                'question' => $text,
                'category' => $this->text($q['category'] ?? ''),
                'difficulty' => in_array($q['difficulty'] ?? '', ['easy', 'medium', 'hard'], true) ? $q['difficulty'] : 'medium',
                'answers' => $answers,
                'correct' => (int) array_search($right, $answers, true),
            ];
        }
        if ($out === []) {
            throw new RuntimeException('No questions available.');
        }

        return $out;
    }

    private function text(mixed $v): string
    {
        return mb_substr(trim(html_entity_decode(rawurldecode((string) $v), ENT_QUOTES | ENT_HTML5)), 0, 300);
    }
}
