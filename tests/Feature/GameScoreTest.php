<?php

use App\Models\FamilyMember;
use App\Models\GameScore;
use App\Models\User;

function scoreFamily(): array
{
    $owner = createAdminUser();
    $kid = User::factory()->create();
    $kid->assignRole('child');
    FamilyMember::factory()->create(['user_id' => $owner->id, 'linked_user_id' => $kid->id, 'name' => 'Pat', 'nickname' => null]);

    return [$owner, $kid];
}

test('a finished game is stored and says where it stands', function () {
    [$owner, $kid] = scoreFamily();

    $first = $this->actingAs($owner)->postJson('/games/scores', ['game' => 'sudoku', 'level' => 'easy', 'score' => 400])->assertCreated();
    expect($first->json('first'))->toBeTrue()->and($first->json('personal_best'))->toBeTrue()->and($first->json('rank'))->toBe(1);

    $slower = $this->actingAs($owner)->postJson('/games/scores', ['game' => 'sudoku', 'level' => 'easy', 'score' => 500])->json();
    expect($slower['personal_best'])->toBeFalse()->and($slower['previous'])->toBe(400);

    // the kid's faster time takes first place; a lower time is better for time games
    $kidRun = $this->actingAs($kid)->postJson('/games/scores', ['game' => 'sudoku', 'level' => 'easy', 'score' => 300])->json();
    expect($kidRun['rank'])->toBe(1)->and($kidRun['players'])->toBe(2);
    expect(GameScore::where('user_id', $owner->id)->count())->toBe(3);
    expect(GameScore::where('player_id', $kid->id)->first()->family_member_id)->not->toBeNull();
});

test('for point games a higher score wins', function () {
    [$owner, $kid] = scoreFamily();
    $this->actingAs($owner)->postJson('/games/scores', ['game' => '2048', 'level' => 'classic', 'score' => 2000])->assertCreated();
    $r = $this->actingAs($kid)->postJson('/games/scores', ['game' => '2048', 'level' => 'classic', 'score' => 3000])->json();
    expect($r['rank'])->toBe(1);
    $r = $this->actingAs($owner)->postJson('/games/scores', ['game' => '2048', 'level' => 'classic', 'score' => 2500])->json();
    expect($r['rank'])->toBe(2)->and($r['personal_best'])->toBeTrue();
});

test('unknown games, levels and out of range scores are refused', function () {
    [$owner] = scoreFamily();
    $this->actingAs($owner)->postJson('/games/scores', ['game' => 'poker', 'level' => 'easy', 'score' => 10])->assertStatus(422);
    $this->actingAs($owner)->postJson('/games/scores', ['game' => 'sudoku', 'level' => 'nightmare', 'score' => 100])->assertStatus(422);
    $this->actingAs($owner)->postJson('/games/scores', ['game' => 'sudoku', 'level' => 'easy', 'score' => 1])->assertStatus(422);
    $this->actingAs($owner)->postJson('/games/scores', ['game' => 'math', 'level' => 'add', 'score' => 999])->assertStatus(422);
    $this->actingAs($owner)->postJson('/games/scores', ['game' => 'sudoku', 'level' => 'easy'])->assertStatus(422);
    expect(GameScore::count())->toBe(0);
});

test('the leaderboard shows each person once with their best, and only their own family', function () {
    [$owner, $kid] = scoreFamily();
    foreach ([500, 350] as $s) {
        $this->actingAs($owner)->postJson('/games/scores', ['game' => 'sudoku', 'level' => 'easy', 'score' => $s]);
    }
    $this->actingAs($kid)->postJson('/games/scores', ['game' => 'sudoku', 'level' => 'easy', 'score' => 420]);

    $stranger = createAdminUser();
    $this->actingAs($stranger)->postJson('/games/scores', ['game' => 'sudoku', 'level' => 'easy', 'score' => 10]);

    $this->actingAs($kid)->get('/games/leaderboard')->assertOk()->assertInertia(function ($page) use ($owner) {
        $board = $page->toArray()['props']['boards']['sudoku|easy'];
        expect($board)->toHaveCount(2)
            ->and($board[0]['player_id'])->toBe($owner->id)->and($board[0]['best'])->toBe(350)->and($board[0]['plays'])->toBe(2)
            ->and($board[1]['name'])->toBe('Pat')->and($board[1]['best'])->toBe(420);
    });
});

test('guests cannot post or read scores', function () {
    $this->postJson('/games/scores', ['game' => 'sudoku', 'level' => 'easy', 'score' => 100])->assertUnauthorized();
    $this->get('/games/leaderboard')->assertRedirect('/login');
});

test('every new game page opens for parents and kids', function () {
    $parent = createUserWithRole('parent');
    $kid = createUserWithRole('child');
    foreach (['wordsearch', 'wordguess', 'minesweeper', '2048', 'math', 'leaderboard', 'photopuzzle', 'crossword', 'scavenger'] as $page) {
        $this->actingAs($parent)->get("/games/$page")->assertOk();
        $this->actingAs($kid)->get("/games/$page")->assertOk();
    }
});

test('the word search offers the family spelling lists, and only their own', function () {
    $owner = createAdminUser();
    $list = new App\Models\SpellingList(['title' => 'Week 3', 'words' => ['planet', 'rocket']]);
    $list->user_id = $owner->id;
    $list->save();
    $other = createAdminUser();
    $theirs = new App\Models\SpellingList(['title' => 'Secret', 'words' => ['nope']]);
    $theirs->user_id = $other->id;
    $theirs->save();

    $this->actingAs($owner)->get('/games/wordsearch')->assertOk()->assertInertia(function ($page) {
        $lists = $page->toArray()['props']['lists'];
        expect($lists)->toHaveCount(1)->and($lists[0]['title'])->toBe('Week 3');
    });
});
