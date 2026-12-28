<?php

use App\Models\FamilyMember;
use App\Models\GridGame;
use App\Models\User;
use App\Services\GridGameRules;

function duelPair(): array
{
    $parent = createAdminUser();
    $kid = User::factory()->create();
    $kid->assignRole('child');
    FamilyMember::factory()->create(['user_id' => $parent->id, 'name' => 'Kid', 'linked_user_id' => $kid->id]);

    return [$parent, $kid];
}

test('rules detect wins in every direction and gravity drops discs', function () {
    $b = GridGameRules::emptyBoard('tictactoe');
    foreach ([0, 4, 8] as $i) {
        $b[$i] = 1;
    }
    expect(GridGameRules::winner('tictactoe', $b))->toBe(1);

    $c = GridGameRules::emptyBoard('connect4');
    foreach ([0, 0, 0, 0] as $col) {
        $c = GridGameRules::applyMove('connect4', $c, $col, 2);
    }
    expect(GridGameRules::winner('connect4', $c))->toBe(2)
        ->and(GridGameRules::applyMove('connect4', $c, 0, 1))->not->toBeNull()
        ->and(GridGameRules::applyMove('connect4', $c, 9, 1))->toBeNull();
});

test('players alternate turns and the winner is recorded', function () {
    [$parent, $kid] = duelPair();
    $id = $this->actingAs($parent)->postJson('/games/duels', ['kind' => 'tictactoe', 'opponent_id' => $kid->id])
        ->assertCreated()->json('id');

    $this->actingAs($kid)->postJson("/games/duels/$id/move", ['move' => 0])->assertForbidden();

    foreach ([[$parent, 0], [$kid, 3], [$parent, 1], [$kid, 4]] as [$who, $m]) {
        $this->actingAs($who)->postJson("/games/duels/$id/move", ['move' => $m])->assertNoContent();
    }
    $this->actingAs($parent)->postJson("/games/duels/$id/move", ['move' => 3])->assertStatus(422); // taken
    $this->actingAs($parent)->postJson("/games/duels/$id/move", ['move' => 2])->assertNoContent();

    $g = GridGame::find($id);
    expect($g->status)->toBe('won')->and($g->winner_id)->toBe($parent->id);
    $this->actingAs($kid)->postJson("/games/duels/$id/move", ['move' => 5])->assertStatus(422);
    $this->actingAs($kid)->get("/games/duels/$id")->assertOk();
    $this->actingAs($kid)->get('/games/duels')->assertOk();
    $this->actingAs($parent)->get('/games/memory')->assertOk();
});

test('duels need a family opponent and outsiders are blocked', function () {
    [$parent, $kid] = duelPair();
    $stranger = createAdminUser();
    $this->actingAs($parent)->postJson('/games/duels', ['kind' => 'connect4', 'opponent_id' => $stranger->id])->assertStatus(422);

    $id = $this->actingAs($parent)->postJson('/games/duels', ['kind' => 'connect4', 'opponent_id' => $kid->id])->json('id');
    $this->actingAs($stranger)->get("/games/duels/$id")->assertForbidden();
    $this->actingAs($stranger)->deleteJson("/games/duels/$id")->assertForbidden();
});

test('duel wins count toward the game night leaderboard', function () {
    [$parent, $kid] = duelPair();
    $id = $this->actingAs($parent)->postJson('/games/duels', ['kind' => 'tictactoe', 'opponent_id' => $kid->id])->json('id');
    foreach ([[$parent, 0], [$kid, 3], [$parent, 1], [$kid, 4], [$parent, 2]] as [$who, $m]) {
        $this->actingAs($who)->postJson("/games/duels/$id/move", ['move' => $m]);
    }

    $this->actingAs($parent)->get('/games')->assertInertia(
        fn ($page) => $page->where('leaderboard.0.name', $parent->name)->where('leaderboard.0.wins', 1)
    );
});

test('family changes are broadcast on the private family channel when realtime is on', function () {
    \Illuminate\Support\Facades\Event::fake([\App\Events\FamilyDataChanged::class]);
    config(['broadcasting.default' => 'reverb']);
    [$parent, $kid] = duelPair();

    $this->actingAs($parent)->postJson('/games/duels', ['kind' => 'tictactoe', 'opponent_id' => $kid->id])->assertCreated();

    \Illuminate\Support\Facades\Event::assertDispatched(
        \App\Events\FamilyDataChanged::class,
        fn ($e) => $e->familyId === $parent->id && $e->resource === 'games'
            && $e->broadcastOn()[0]->name === 'private-family.'.$parent->id
    );

    // Only members of that family may subscribe.
    expect($kid->familyOwnerId())->toBe($parent->id);
});

test('checkers: the opening has seven moves, captures are compulsory, and a piece keeps jumping', function () {
    $b = App\Services\DuelRules::emptyBoard('checkers');
    expect(App\Services\DuelRules::checkersMoves($b, 1))->toHaveCount(7)
        ->and(App\Services\DuelRules::checkersMoves($b, 2))->toHaveCount(7);

    // a lone red man at row 5 col 0; two blue men to jump on the way up
    $cells = array_fill(0, 65, null);
    $cells[5 * 8 + 0] = 1;
    $cells[4 * 8 + 1] = 2;
    $cells[2 * 8 + 3] = 2;
    $cells[0 * 8 + 5] = 2; // out of the way, keeps blue alive
    expect(App\Services\DuelRules::checkersMoves($cells, 1))->toBe([40 * 64 + 26]);

    $r = App\Services\DuelRules::play('checkers', $cells, 40 * 64 + 26, 1);
    expect($r['again'])->toBeTrue()
        ->and($r['board'][64])->toBe(26)
        ->and($r['board'][33])->toBeNull();

    // the second hop is the only legal move and the capture finishes the turn
    expect(App\Services\DuelRules::checkersMoves($r['board'], 1))->toBe([26 * 64 + 12]);
    $r2 = App\Services\DuelRules::play('checkers', $r['board'], 26 * 64 + 12, 1);
    expect($r2['again'])->toBeFalse()->and($r2['board'][64])->toBeNull()->and($r2['board'][19])->toBeNull();

    // illegal: moving the wrong colour or a quiet move while a jump exists
    expect(App\Services\DuelRules::play('checkers', $cells, 5 * 8 * 64 + 4 * 8, 1))->toBeNull();
});

test('checkers: reaching the far row crowns a king, and a player with no moves loses', function () {
    $cells = array_fill(0, 65, null);
    $cells[1 * 8 + 0] = 1;
    $cells[7 * 8 + 0] = 2;
    $r = App\Services\DuelRules::play('checkers', $cells, 8 * 64 + 1, 1);
    expect($r['board'][1])->toBe(3);

    $cells = array_fill(0, 65, null);
    $cells[7 * 8 + 0] = 2; // a blue man on its last row has nowhere to go
    $cells[5 * 8 + 2] = 1;
    $r = App\Services\DuelRules::play('checkers', $cells, 42 * 64 + 33, 1);
    expect($r['winner'])->toBe(1);
});

test('dots and boxes: closing a box scores it and keeps the turn, and the game ends with a count', function () {
    $b = App\Services\DuelRules::emptyBoard('dots');
    expect($b)->toHaveCount(56);
    // box 0 has edges 0 (top), 4 (bottom), 20 (left), 21 (right)
    foreach ([0, 4, 20] as $e) {
        $b = App\Services\DuelRules::play('dots', $b, $e, 2)['board'];
    }
    $r = App\Services\DuelRules::play('dots', $b, 21, 1);
    expect($r['again'])->toBeTrue()->and($r['board'][40])->toBe(1)
        ->and(App\Services\DuelRules::play('dots', $r['board'], 21, 2))->toBeNull()
        ->and(App\Services\DuelRules::play('dots', $b, 40, 1))->toBeNull();

    // one edge from the end: box 15 is the last open box and player one closes it for a 9-7 win
    $full = array_fill(0, 56, 1);
    foreach (range(40, 46) as $i) {
        $full[$i] = 2;
    }
    $full[55] = null;
    $full[39] = null;
    $end = App\Services\DuelRules::play('dots', $full, 39, 1);
    expect($end['winner'])->toBe(1)->and($end['draw'])->toBeFalse();
});

test('battleship: fleets are valid, shots hit or miss, and the viewer never sees the other fleet until the end', function () {
    $b = App\Services\DuelRules::emptyBoard('battleship');
    foreach (['f1', 'f2'] as $f) {
        expect(count(array_filter($b[$f])))->toBe(14);
    }
    $hit = array_search(true, array_map(fn ($v) => $v !== null, $b['f2']), true);
    $r = App\Services\DuelRules::play('battleship', $b, $hit, 1);
    expect($r['board']['s1'][$hit])->toBe(2)->and(App\Services\DuelRules::play('battleship', $r['board'], $hit, 1))->toBeNull();

    $view = App\Services\DuelRules::viewFor($r['board'], 1, false);
    expect($view['enemy'])->toBeNull()->and($view)->not->toHaveKey('f2')
        ->and(App\Services\DuelRules::viewFor($r['board'], 1, true)['enemy'])->toBe($b['f2']);

    // sink everything and the shooter wins
    $last = null;
    foreach ($b['f2'] as $i => $ship) {
        if ($ship !== null) {
            $last = App\Services\DuelRules::play('battleship', $b, $i, 1);
            $b = $last['board'];
        }
    }
    expect($last['winner'])->toBe(1);
});

test('duels of the new kinds can be started and played over HTTP, and battleship never leaks the other fleet', function () {
    [$parent, $kid] = duelPair();
    foreach (['checkers', 'dots', 'battleship'] as $kind) {
        $id = $this->actingAs($parent)->postJson('/games/duels', ['kind' => $kind, 'opponent_id' => $kid->id])->assertCreated()->json('id');
        $this->actingAs($parent)->get("/games/duels/$id")->assertOk()->assertInertia(function ($page) use ($kind) {
            $game = $page->toArray()['props']['game'];
            expect($game['kind'])->toBe($kind);
            if ($kind === 'battleship') {
                expect($game['board'])->toBe([])->and($game['view']['enemy'])->toBeNull()
                    ->and(count(array_filter($game['view']['fleet'])))->toBe(14);
            }
        });
    }

    $dots = GridGame::where('kind', 'dots')->first();
    $this->actingAs($parent)->postJson("/games/duels/{$dots->id}/move", ['move' => 0])->assertNoContent();
    expect($dots->fresh()->current_turn_user_id)->toBe($kid->id);
    $this->actingAs($kid)->postJson("/games/duels/{$dots->id}/move", ['move' => 0])->assertStatus(422);

    $ck = GridGame::where('kind', 'checkers')->first();
    $this->actingAs($parent)->get("/games/duels/{$ck->id}")->assertInertia(fn ($p) => expect($p->toArray()['props']['game']['legal'])->toHaveCount(7));
    $this->actingAs($kid)->get("/games/duels/{$ck->id}")->assertInertia(fn ($p) => expect($p->toArray()['props']['game']['legal'])->toBe([]));
});
