<?php

use App\Models\FamilyMember;
use App\Models\Memory;
use App\Models\Pet;
use App\Models\Place;
use App\Models\PlaceVisit;
use Illuminate\Support\Facades\Http;

function familyWithRecords(): array
{
    $owner = createAdminUser();
    $make = function (string $name, string $birth) use ($owner) {
        $m = FamilyMember::factory()->create(['user_id' => $owner->id, 'name' => $name, 'nickname' => null]);
        $m->birthdate = $birth;
        $m->save();

        return $m;
    };
    $ana = $make('Ana', '1980-03-10');
    $ben = $make('Ben', '2010-07-04');
    $cy = $make('Cy', '2015-11-30');

    $q = new Memory(['author_id' => $owner->id, 'family_member_id' => $cy->id, 'kind' => 'quote', 'body' => 'Why is the moon following us', 'happened_on' => '2024-05-01']);
    $q->user_id = $owner->id;
    $q->save();
    $mem = new Memory(['author_id' => $owner->id, 'kind' => 'memory', 'title' => 'The big snow day', 'body' => 'x', 'happened_on' => '2022-01-20']);
    $mem->user_id = $owner->id;
    $mem->save();

    foreach ([['Lake Park', 'been', 5], ['Dino Museum', 'been', 3], ['Pizza Barn', 'been', 4], ['Sky Zoo', 'want', null]] as [$n, $st, $r]) {
        $p = new Place(['name' => $n, 'category' => 'other', 'status' => $st, 'rating' => $r]);
        $p->user_id = $owner->id;
        $p->author_id = $owner->id;
        $p->save();
        if ($n === 'Lake Park') {
            $v = new PlaceVisit(['visited_on' => '2026-06-01']);
            $v->user_id = $owner->id;
            $v->place_id = $p->id;
            $v->save();
        }
    }
    $pet = new Pet(['name' => 'Rex', 'species' => 'dog']);
    $pet->user_id = $owner->id;
    $pet->save();

    return [$owner];
}

test('family trivia is made from the family own records and never calls the outside service', function () {
    Http::fake();
    [$owner] = familyWithRecords();

    $questions = $this->actingAs($owner)->getJson('/games/trivia/questions?amount=20&category=0')->assertOk()->json('questions');

    Http::assertNothingSent();
    expect($questions)->not->toBeEmpty();
    foreach ($questions as $q) {
        expect($q['answers'])->toHaveCount(count(array_unique($q['answers'])))
            ->and($q['correct'])->toBeInt()->toBeLessThan(count($q['answers']))
            ->and(count($q['answers']))->toBeGreaterThanOrEqual(3)
            ->and($q)->not->toHaveKey('kind');
    }
    $text = collect($questions)->pluck('question')->implode(' | ');
    // every question we can make from this data, with the right answer in the right slot
    $byKind = fn (string $needle) => collect($questions)->first(fn ($q) => str_contains($q['question'], $needle));
    $quote = $byKind('moon following');
    expect($quote['answers'][$quote['correct']])->toBe('Cy');
    $oldest = $byKind('oldest person');
    expect($oldest['answers'][$oldest['correct']])->toBe('Ana');
    $stars = $byKind('five stars');
    expect($stars['answers'][$stars['correct']])->toBe('Lake Park');
    $wish = $byKind('wish list');
    expect($wish['answers'][$wish['correct']])->toBe('Sky Zoo');
    $latest = $byKind('most recently');
    expect($latest['answers'][$latest['correct']])->toBe('Lake Park');
    $year = $byKind('big snow day');
    expect($year['answers'][$year['correct']])->toBe('2022');
    expect($text)->toContain('Ana');
});

test('family trivia respects permissions and says what is missing when there is too little', function () {
    $kid = createUserWithRole('child');
    $this->actingAs($kid)->getJson('/games/trivia/questions?amount=5&category=0')->assertStatus(422)
        ->assertJsonPath('message', fn ($m) => str_contains($m, 'Add a few'));

    // a family with data, seen by someone who can't view memories, gets no quote questions
    [$owner] = familyWithRecords();
    $owner->syncRoles([]);
    $owner->syncPermissions(['lists.view', 'family.view']);
    $questions = $this->actingAs($owner)->getJson('/games/trivia/questions?amount=20&category=0')->assertOk()->json('questions');
    expect(collect($questions)->pluck('question')->implode(' '))->not->toContain('moon following')->not->toContain('five stars');
});

test('the trivia page offers the family topic first', function () {
    $owner = createAdminUser();
    $this->actingAs($owner)->get('/games/trivia')->assertInertia(fn ($p) => expect($p->toArray()['props']['categories'][0])->toBe(['id' => 0, 'name' => 'About our family']));
});
