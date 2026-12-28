<?php

namespace App\Services;

use App\Models\FamilyMember;
use App\Models\Memory;
use App\Models\Pet;
use App\Models\Place;
use App\Models\PlaceVisit;
use App\Models\User;
use Carbon\CarbonInterface;
use RuntimeException;

/**
 * "About our family" trivia: multiple-choice questions made from the family's own records (birthdays, quoted memories, places,
 * pets). Nothing leaves the server. Each source is only used when the viewer may see it (family / memories / places / pets view),
 * the same shape as TriviaService so the trivia page plays them unchanged, and a question is only made when it has one clearly
 * right answer (no ties, at least two believable wrong ones).
 */
class FamilyTriviaService
{
    public const CATEGORY = 0;

    private const SPECIES = ['dog', 'cat', 'rabbit', 'bird', 'fish', 'hamster', 'horse', 'turtle', 'guinea pig', 'lizard'];

    /**
     * @return list<array{question: string, category: string, difficulty: string, answers: list<string>, correct: int}>
     *
     * @throws RuntimeException when the family has too little recorded to ask anything
     */
    public function questions(User $viewer, int $amount): array
    {
        $owner = $viewer->familyOwnerId();
        $today = $viewer->localNow();
        $pool = [];

        if ($viewer->can('family.view')) {
            $members = FamilyMember::where('user_id', $owner)->get(['id', 'name', 'birthdate']);
            $pool = [...$pool, ...$this->fromMembers($members->all(), $today)];
        }
        if ($viewer->can('memories.view')) {
            $names = FamilyMember::where('user_id', $owner)->pluck('name', 'id')->all();
            $pool = [...$pool, ...$this->fromMemories($owner, $names)];
        }
        if ($viewer->can('places.view')) {
            $pool = [...$pool, ...$this->fromPlaces($owner)];
        }
        if ($viewer->can('pets.view')) {
            $pool = [...$pool, ...$this->fromPets($owner)];
        }

        if (count($pool) < 3) {
            throw new RuntimeException('Add a few birthdays, memories, places or pets first and there will be questions about your family.');
        }

        shuffle($pool);
        // never more than two of the same kind in one round, so one rich table of data doesn't take over
        $taken = [];
        $out = [];
        foreach ($pool as $q) {
            if (($taken[$q['kind']] ?? 0) >= 2 && count($pool) > $amount * 2) {
                continue;
            }
            $taken[$q['kind']] = ($taken[$q['kind']] ?? 0) + 1;
            unset($q['kind']);
            $out[] = $q;
            if (count($out) >= $amount) {
                break;
            }
        }

        return $out;
    }

    /**
     * @param  list<FamilyMember>  $members
     * @return list<array<string, mixed>>
     */
    private function fromMembers(array $members, CarbonInterface $today): array
    {
        $dated = array_values(array_filter($members, fn (FamilyMember $m) => $m->birthdate !== null));
        $out = [];

        foreach ($dated as $m) {
            $month = $m->birthdate->month;
            $others = array_values(array_filter($dated, fn (FamilyMember $o) => $o->birthdate->month !== $month));
            // one wrong answer per distinct month, so "born in March" can never fit two options
            $byMonth = [];
            foreach ($others as $o) {
                $byMonth[$o->birthdate->month] = $o->name;
            }
            $sameMonth = array_filter($dated, fn (FamilyMember $o) => $o->id !== $m->id && $o->birthdate->month === $month);
            if ($sameMonth === []) {
                $out[] = $this->make('birthday', 'Our family', 'Whose birthday is in '.$m->birthdate->format('F').'?', $m->name, array_values($byMonth));
            }

            $age = (int) $m->birthdate->diffInYears($today);
            if ($age >= 1 && $age < 100) {
                $wrong = array_filter([$age - 2, $age - 1, $age + 1, $age + 2, $age + 3], fn (int $a) => $a >= 0);
                $out[] = $this->make('age', 'Our family', 'How old is '.$m->name.' right now?', (string) $age, array_map('strval', array_values($wrong)));
            }
        }

        if (count($dated) >= 3) {
            usort($dated, fn (FamilyMember $a, FamilyMember $b) => $a->birthdate <=> $b->birthdate);
            if ($dated[0]->birthdate != $dated[1]->birthdate) {
                $out[] = $this->make('oldest', 'Our family', 'Who is the oldest person in the family?', $dated[0]->name, array_map(fn ($m) => $m->name, array_slice($dated, 1)));
            }
            $last = count($dated) - 1;
            if ($dated[$last]->birthdate != $dated[$last - 1]->birthdate) {
                $out[] = $this->make('youngest', 'Our family', 'Who is the youngest person in the family?', $dated[$last]->name, array_map(fn ($m) => $m->name, array_slice($dated, 0, $last)));
            }
        }

        return array_values(array_filter($out));
    }

    /**
     * @param  array<int, string>  $names
     * @return list<array<string, mixed>>
     */
    private function fromMemories(int $owner, array $names): array
    {
        $out = [];
        $memories = Memory::where('user_id', $owner)->orderByDesc('happened_on')->limit(80)->get();

        foreach ($memories as $m) {
            if ($m->kind === 'quote' && $m->family_member_id && isset($names[$m->family_member_id]) && mb_strlen($m->body) <= 140) {
                $speaker = $names[$m->family_member_id];
                $others = array_values(array_filter($names, fn ($n) => $n !== $speaker));
                $out[] = $this->make('quote', 'Things we said', 'Who said “'.trim($m->body).'”?', $speaker, $others);
            }
            if ($m->title && mb_strlen($m->title) <= 100) {
                $year = $m->happened_on->year;
                $out[] = $this->make('memory-year', 'Our memories', 'In which year was “'.trim($m->title).'”?', (string) $year, [(string) ($year - 2), (string) ($year - 1), (string) ($year + 1), (string) ($year + 2)]);
            }
        }

        return array_values(array_filter($out));
    }

    /** @return list<array<string, mixed>> */
    private function fromPlaces(int $owner): array
    {
        $places = Place::where('user_id', $owner)->get(['id', 'name', 'status', 'rating']);
        $out = [];

        $top = $places->filter(fn ($p) => $p->status === 'been' && $p->rating === 5)->values();
        $rest = $places->filter(fn ($p) => $p->id !== ($top[0]->id ?? 0) && $p->rating !== 5)->pluck('name')->all();
        if ($top->count() === 1) {
            $out[] = $this->make('place-rating', 'Places we go', 'Which of these places did we give five stars?', $top[0]->name, $rest);
        }

        $wish = $places->where('status', 'want')->values();
        $been = $places->where('status', 'been')->pluck('name')->all();
        if ($wish->isNotEmpty()) {
            $pick = $wish->random();
            $out[] = $this->make('place-wish', 'Places we go', 'Which of these places is still on our wish list?', $pick->name, $been);
        }

        $visits = PlaceVisit::where('user_id', $owner)->orderByDesc('visited_on')->limit(2)->get();
        if ($visits->count() >= 1 && ($visits->count() === 1 || $visits[0]->visited_on != $visits[1]->visited_on)) {
            $latest = $places->firstWhere('id', $visits[0]->place_id);
            if ($latest) {
                $out[] = $this->make('place-latest', 'Places we go', 'Which place did we visit most recently?', $latest->name, $places->where('id', '!=', $latest->id)->pluck('name')->all());
            }
        }

        return array_values(array_filter($out));
    }

    /** @return list<array<string, mixed>> */
    private function fromPets(int $owner): array
    {
        $pets = Pet::where('user_id', $owner)->get(['id', 'name', 'species', 'birthdate']);
        $out = [];

        foreach ($pets as $p) {
            $out[] = $this->make('pet-kind', 'Our pets', 'What kind of animal is '.$p->name.'?', ucfirst($p->species), array_map('ucfirst', self::SPECIES));
        }

        $dated = $pets->filter(fn ($p) => $p->birthdate !== null)->sortBy('birthdate')->values();
        if ($dated->count() >= 3 && $dated[0]->birthdate != $dated[1]->birthdate) {
            $out[] = $this->make('pet-oldest', 'Our pets', 'Which pet is the oldest?', $dated[0]->name, $dated->slice(1)->pluck('name')->all());
        }

        return array_values(array_filter($out));
    }

    /**
     * One question: the right answer plus up to three distinct wrong ones (null when fewer than two remain).
     *
     * @param  list<string>  $wrongPool
     * @return array<string, mixed>|null
     */
    private function make(string $kind, string $category, string $question, string $right, array $wrongPool): ?array
    {
        $wrong = array_values(array_unique(array_filter($wrongPool, fn ($w) => $w !== '' && mb_strtolower($w) !== mb_strtolower($right))));
        if ($wrong === [] || count($wrong) < 2) {
            return null;
        }
        shuffle($wrong);
        $answers = [...array_slice($wrong, 0, 3), $right];
        shuffle($answers);

        return [
            'kind' => $kind,
            'question' => mb_substr($question, 0, 300),
            'category' => $category,
            'difficulty' => 'medium',
            'answers' => array_map(fn ($a) => mb_substr($a, 0, 300), $answers),
            'correct' => (int) array_search($right, $answers, true),
        ];
    }
}
